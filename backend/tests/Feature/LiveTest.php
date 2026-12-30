<?php

namespace Tests\Feature;

use App\Models\Cycle;
use App\Models\ExchangeRate;
use App\Models\LiveData;
use App\Models\Plot;
use App\Models\Subscription;
use App\Services\Live\Cog;
use App\Services\Live\Field;
use App\Services\Live\Live;
use App\Services\Live\Prices;
use App\Services\Live\Soil;
use App\Support\Access;
use App\Support\Catalog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Soil, fields from above, fires, prices and rates. No test calls the outside world. */
class LiveTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-01-05 12:00', 'Africa/Harare'));
        Http::preventStrayRequests();
    }

    private function hold(string $key, array $data): void
    {
        LiveData::updateOrCreate(['key' => $key], ['data' => $data, 'fetched_at' => now()]);
    }

    /** A small picture in the same layout as the real ones: 64 by 64, cut in squares of 32. $at: col, row, band => value. */
    private function tif(callable $at, int $bytes, int $bands, bool $diff, float $step, float $x, float $y): string
    {
        [$tiles, $n] = [[], 64];
        for ($t = 0; $t < 4; $t++) {
            $raw = '';
            for ($r = 0; $r < 32; $r++) {
                $row = [];
                for ($c = 0; $c < 32; $c++) {
                    for ($b = 0; $b < $bands; $b++) {
                        $row[] = $at($c + 32 * ($t % 2), $r + 32 * intdiv($t, 2), $b);
                    }
                }
                for ($i = count($row) - 1; $diff && $i >= $bands; $i--) {
                    $row[$i] = ($row[$i] - $row[$i - $bands]) & ($bytes === 1 ? 0xFF : 0xFFFF);
                }
                $raw .= pack($bytes === 1 ? 'C*' : 'v*', ...$row);
            }
            $tiles[] = gzcompress($raw);
        }
        $tags = [256 => [3, 1, $n], 257 => [3, 1, $n], 258 => [3, 1, $bytes * 8], 259 => [3, 1, 8], 277 => [3, 1, $bands], 284 => [3, 1, 1], 317 => [3, 1, $diff ? 2 : 1], 322 => [3, 1, 32], 323 => [3, 1, 32], 324 => [4, 4, 400], 325 => [4, 4, 420], 33550 => [12, 3, 440], 33922 => [12, 6, 470]];
        $ifd = pack('v', count($tags));
        foreach ($tags as $tag => [$type, $count, $v]) {
            $ifd .= pack('vvVV', $tag, $type, $count, $v);
        }
        $file = str_pad("II*\0".pack('V', 8).$ifd, 400, "\0");
        $pos = 6000; // past the part that is read first
        $where = [];
        foreach ($tiles as $t) {
            $where[] = $pos;
            $pos += strlen($t);
        }
        $file .= pack('V4', ...$where).str_repeat("\0", 4).pack('V4', ...array_map('strlen', $tiles));
        $file = str_pad($file, 440, "\0").pack('e3', $step, $step, 0);
        $file = str_pad($file, 470, "\0").pack('e6', 0, 0, 0, $x, $y, 0);

        return str_pad($file, 6000, "\0").implode('', $tiles);
    }

    private function part(string $file, $r)
    {
        preg_match('/bytes=(\d+)-(\d+)/', $r->header('Range')[0], $m);

        return Http::response(substr($file, (int) $m[1], $m[2] - $m[1] + 1), 206);
    }

    public function test_a_window_is_read_across_the_squares_of_a_large_picture(): void
    {
        $file = $this->tif(fn ($c, $r, $b) => $c * 300 + $r * 7 + $b, 2, 2, true, 10, 1000, 9000);
        Http::fake(fn ($r) => $this->part($file, $r));
        $f = Cog::open(['a' => 'https://maps.example.test/a.tif']);
        $this->assertSame([30, 28], Cog::at($f['a'], 1305, 8715));
        $w = Cog::window($f, 30, 28, 6, 8)['a'];
        for ($r = 0; $r < 8; $r++) {
            for ($c = 0; $c < 6; $c++) {
                $this->assertSame((30 + $c) * 300 + (28 + $r) * 7 + 1, $w[1][$r][$c]);
            }
        }
        // The corner of a real satellite picture, as its owner publishes it.
        [$e, $n] = Cog::utm(-17.175696189, 31.119593129, 32736);
        $this->assertEqualsWithDelta(300000, $e, 2);
        $this->assertEqualsWithDelta(8100040, $n, 2);
        Http::assertSent(fn ($r) => $r->hasHeader('Range') && ! str_contains($r->url(), 'farm'));
    }

    public function test_a_server_that_sends_the_whole_file_is_refused(): void
    {
        Http::fake(fn () => Http::response('everything', 200));
        $this->expectException(\RuntimeException::class);
        Cog::open(['a' => 'https://maps.example.test/a.tif']);
    }

    public function test_the_soil_at_the_pin_gives_lime_for_the_crop_and_the_size_of_the_field(): void
    {
        [$user, $farm] = $this->farm();
        $this->use($farm);
        [$x, $y] = Cog::mercator(-17.3, 31.33);
        // pH 5.0, other layers a plain number. The value beside the middle is a road without data.
        $raw = ['ph' => 50, 'nitrogen_total' => 63, 'clay_content' => 12, 'sand_content' => 80, 'texture_class' => 9, 'bedrock_depth' => 200];
        Http::fake(function ($r) use ($raw, $x, $y) {
            $name = basename($r->url(), '.tif');
            $bands = $name === 'texture_class' || $name === 'bedrock_depth' ? 2 : 4;

            return $this->part($this->tif(fn ($c, $l, $b) => $c === 31 && $name !== 'texture_class' ? 255 : ($b >= $bands / 2 && $name !== 'texture_class' ? 2 : $raw[$name] ?? 20), 1, $bands, false, 30, $x - 32 * 30, $y + 32 * 30), $r);
        });
        $d = app(Soil::class)->fetch('-17.3000,31.3300');
        $this->assertSame([5.0, 4.8, 5.2], $d['ph']);
        $this->assertSame(0.88, $d['n'][0], 'Nitrogen is stored on another scale than the rest.');
        $this->assertSame(9, $d['texture']);

        $plot = Plot::create(['name' => 'River field', 'kind' => 'field', 'hectares' => 2, 'latitude' => -17.3, 'longitude' => 31.33]);
        Cycle::create(['name' => 'Maize 1', 'enterprise' => 'maize', 'started_on' => today(), 'status' => 'active', 'quantity' => 1, 'plot_id' => $plot->id]);
        $this->hold('soil:-17.3000,31.3300', $d);
        // 1.0 pH too low on soil with 12% clay: 1.2 tonnes, rounded to halves, twice for two hectares.
        $this->assertSame(['want' => 6.0, 'all' => 1.0, 'now' => 1.0], Soil::lime($d, 'maize'));
        $this->assertSame(0.0, Soil::lime($d, 'blueberry')['now'], 'Blueberries want acid soil.');
        $this->actingAs($user)->get('/admin/soil')->assertOk()->assertSee('River field')->assertSee('Sandy loam')->assertSee('40 bags of 50 kg')->assertSee('This is an estimate');
        $this->assertStringContainsString('too acid', collect(app(Live::class)->findings())->firstWhere('theme', 'place')['title']);
    }

    public function test_a_field_is_seen_from_above_and_clouds_are_left_out(): void
    {
        [$user, $farm] = $this->farm();
        $this->use($farm);
        [$e, $n] = Cog::utm(-17.3, 31.33, 32736);
        [$left, $top] = [floor($e / 20) * 20 - 320, floor($n / 20) * 20 + 320];
        $asked = null;
        Http::fake(function ($r) use ($left, $top, &$asked) {
            if (str_contains($r->url(), 'search')) {
                $asked = $r->data();
                $scene = fn ($day, $id) => ['properties' => ['datetime' => "{$day}T08:00:00Z", 'proj:epsg' => 32736, 'earthsearch:boa_offset_applied' => true], 'assets' => collect(['red', 'nir', 'scl'])->mapWithKeys(fn ($b) => [$b => ['href' => "https://maps.example.test/$id/$b.tif"]])->all()];

                return Http::response(['features' => [$scene('2027-01-03', 'cloud'), $scene('2026-12-29', 'clear'), $scene('2026-12-19', 'before')]]);
            }
            $band = basename($r->url(), '.tif');
            if ($band === 'scl') {
                return $this->part($this->tif(fn () => str_contains($r->url(), 'cloud') ? 9 : 4, 1, 1, true, 20, $left, $top), $r);
            }
            // The east side of the field has much less near-infrared.
            $weak = str_contains($r->url(), 'clear') ? 1500 : 5000;

            return $this->part($this->tif(fn ($c) => $band === 'red' ? 600 : ($c >= 34 ? $weak : 5000), 2, 1, true, 10, $left, $top), $r);
        });
        $d = app(Field::class)->fetch('-17.30000,31.33000,1', null);
        $this->assertSame(['2026-12-29', '2026-12-19'], array_column($d['shots'], 'date'));
        $this->assertSame(['2027-01-03'], $d['seen']);
        $this->assertFalse($d['more']);
        $this->assertGreaterThan(0.7, $d['shots'][1]['mean']);
        $this->assertEqualsWithDelta(31.35, array_sum([$asked['bbox'][0], $asked['bbox'][2]]) / 2, 1e-6, 'Only a rounded area is sent.');

        Plot::create(['name' => 'River field', 'kind' => 'field', 'hectares' => 1, 'latitude' => -17.3, 'longitude' => 31.33]);
        unset($d['more']);
        $this->hold('field:-17.30000,31.33000,1', $d);
        $look = Field::look(Field::spots()[0], $d);
        $this->assertSame('on the east side', $look['where']);
        $this->actingAs($user)->get('/admin/satellite')->assertOk()->assertSee('River field')->assertSee('Mostly on the east side')->assertSee('class="shade', false);
        $this->assertSame('growth', app(Live::class)->findings()[0]['theme']);

        // A ripening crop may lose green.
        Cycle::create(['name' => 'Maize 1', 'enterprise' => 'maize', 'started_on' => today()->subDays(130), 'status' => 'active', 'quantity' => 1, 'plot_id' => Plot::first()->id]);
        $this->assertSame([], app(Live::class)->findings());
    }

    public function test_a_close_fire_leads_the_day_and_no_farm_is_sent_out(): void
    {
        [$user, $farm] = $this->farm();
        $farm->update(['latitude' => -17.3019, 'longitude' => 31.3306]);
        [, $far] = $this->farm('far@example.test');
        $far->update(['latitude' => -20.15, 'longitude' => 28.58]);
        $head = "latitude,longitude,bright_ti4,scan,track,acq_date,acq_time,satellite,confidence,version,bright_ti5,frp,daynight\n";
        $row = fn ($a, $o, $sure = 'nominal') => "$a,$o,330,0.4,0.4,2027-01-05,0812,N20,$sure,2.0NRT,290,8.5,D\n";
        Http::fake(['*J1_VIIRS*' => Http::response($head.$row(-17.33, 31.3306).$row(-17.335, 31.331).$row(-17.30, 31.34, 'low').$row(-20.40, 28.58)."\n"), '*' => Http::response('', 404)]);
        config(['live.on' => true]);
        $this->use($farm->fresh());
        app(Live::class)->run('fires:'.$farm->weather_key);
        config(['live.on' => false]);
        Http::assertNotSent(fn ($r) => str_contains($r->url(), '17.3') || str_contains($r->url(), '31.3'));

        $this->actingAs($user)->get('/admin')->assertOk()->assertSee('Fire 3.1 km to the south');
        $this->get('/admin/fires')->assertOk()->assertSee('Act now')->assertSee('10:12')->assertDontSee('In Zimbabwe the law');
        // The same reading served the other farm, which has its own answer.
        $this->use($far->fresh());
        $this->assertNull(app(Live::class)->findings()[0] ?? null);
        $this->assertStringContainsString('28 km', app(\App\Services\Live\Fires::class)->facts()[0]);
        $this->assertSame(2, LiveData::where('key', 'like', 'fires:%')->count());
    }

    public function test_prices_are_mended_dated_and_show_the_best_months(): void
    {
        $csv = "date,admin1,admin2,market,market_id,latitude,longitude,category,commodity,commodity_id,unit,priceflag,pricetype,currency,price,usdprice\n";
        $line = fn ($d, $town, $lat, $lon, $food, $coin, $price, $usd, $cat = 'cereals') => "$d,A,B,$town,1,$lat,$lon,$cat,$food,1,KG,actual,Retail,$coin,$price,$usd\n";
        foreach (range(2011, 2015) as $y) {
            foreach (range(1, 12) as $m) {
                $csv .= $line(sprintf('%d-%02d-15', $y, $m), 'Bindura', -17.3, 31.33, 'Maize', 'USD', $y - 2010 + ($m === 2 ? .5 * ($y - 2010) : 0), 1);
            }
        }
        // 10 was written as 1 in the dollar column, and one price is too old.
        $csv .= $line('2026-11-15', 'Bindura', -17.3, 31.33, 'Maize', 'USD', 10, 1).$line('2026-11-15', 'Harare', -17.83, 31.05, 'Maize', 'USD', 12, 12).$line('2024-01-15', 'Mutare', -18.97, 32.65, 'Maize', 'USD', 99, 99).$line('2026-11-15', 'Harare', -17.83, 31.05, 'Soap', 'USD', 1, 1, 'non-food');
        $csv .= $line('2026-11-15', 'Harare', -17.83, 31.05, 'Rice', 'ZWG', 100, 1).$line('2026-11-15', 'Bindura', -17.3, 31.33, 'Rice', 'ZWG', 53, 2).$line('2026-11-15', 'Gweru', -19.4, 29.8, 'Rice', 'ZWG', 50, 2);
        $path = tempnam(sys_get_temp_dir(), 'agt');
        file_put_contents($path, $csv);
        $d = Prices::read($path, true);
        unlink($path);
        $this->assertSame(['Maize|KG|Retail', 'Rice|KG|Retail'], array_keys($d['foods']));
        $maize = $d['foods']['Maize|KG|Retail'];
        $this->assertCount(2, $maize['rows']);
        $this->assertSame(10.0, (float) $maize['rows'][0][6]);
        $this->assertSame(144, $maize['season'][2]);
        $this->assertEqualsWithDelta(3.774, $d['foods']['Rice|KG|Retail']['rows'][0][6], .001, 'The exchange most rows of that day agree on.');

        [$user, $farm] = $this->farm();
        $farm->update(['latitude' => -17.3019, 'longitude' => 31.3306, 'enterprises' => ['maize']]);
        $this->hold('prices:ZW', $d);
        $this->actingAs($user)->get('/admin/prices')->assertOk()->assertSee('February')->assertSee('$10.00')->assertSee('November 2026')->assertSeeInOrder(['Bindura', '0 km away', 'Harare'])->assertDontSee('Mutare');
        $this->get('/admin/prices?food=nonsense')->assertOk();
        $this->use($farm->fresh());
        $this->assertStringContainsString('sells best in February', app(Live::class)->findings()[0]['title']);
        $farm->update(['country' => 'BW']);
        $this->get('/admin/prices')->assertOk()->assertSee('No prices for your country yet');
    }

    public function test_rates_fill_in_and_the_farms_own_rate_wins(): void
    {
        [$user, $farm] = $this->farm();
        $farm->update(['currency' => 'USD']);
        $this->use($farm);
        Http::fake(fn ($r) => Http::response(isset($r['from']) ? [['date' => '2026-12-01', 'quote' => 'ZAR', 'rate' => 16.0], ['date' => '2026-12-28', 'quote' => 'ZAR', 'rate' => 17.5]] : [['date' => '2027-01-05', 'quote' => 'ZAR', 'rate' => 20], ['date' => '2027-01-05', 'quote' => 'ZWG', 'rate' => 25]]));
        config(['live.on' => true]);
        app(Live::class)->run('rates');
        config(['live.on' => false]);
        $this->actingAs($user)->get('/admin/rates')->assertOk()->assertSee('1 USD = 25.00 ZWG')->assertSee('20% weaker');
        $this->get('/admin/finance/invoices/sale/new')->assertOk()->assertSee('&quot;ZAR&quot;:0.05', false);

        ExchangeRate::create(['currency' => 'ZAR', 'date' => '2027-01-04', 'rate' => 0.06]);
        $this->assertSame(0.05, \App\Services\Live\Rates::today('ZAR'));
        ExchangeRate::create(['currency' => 'ZAR', 'date' => '2027-01-05', 'rate' => 0.055]);
        $this->assertSame(0.055, \App\Services\Live\Rates::today('ZAR'));
        // Money in another currency than the dollar, and rates that have grown old.
        $farm->update(['currency' => 'ZAR']);
        $this->use($farm->fresh());
        ExchangeRate::query()->delete();
        $this->assertSame(20.0, \App\Services\Live\Rates::today('USD'));
        $this->assertSame(0.8, \App\Services\Live\Rates::today('ZWG'));
        $this->travel(9)->days();
        $this->assertNull(\App\Services\Live\Rates::today('USD'));
    }

    public function test_every_part_is_a_switch_in_the_package_on_web_and_phone(): void
    {
        [$user, $farm] = $this->farm();
        $farm->update(['latitude' => -17.3019, 'longitude' => 31.3306]);
        $token = $user->createToken('phone')->plainTextToken;
        foreach (array_keys(Live::PARTS) as $p) {
            $this->assertArrayHasKey($p, Catalog::features()['Your own land and prices']);
            Subscription::where('farm_id', $farm->id)->update(['features' => null]);
            app(Access::class)->forget();
            $this->actingAs($user)->get("/admin/$p")->assertOk();
            $this->withHeader('Authorization', "Bearer $token")->getJson("/api/v1/live/$p")->assertOk()->assertJsonStructure(['title', 'intro', 'blocks', 'waiting']);
            Subscription::where('farm_id', $farm->id)->first()->update(['features' => [$p => false]]);
            app(Access::class)->forget();
            $this->assertFalse($this->get("/admin/$p")->isOk(), "$p is still open.");
            $this->assertFalse($this->getJson("/api/v1/live/$p")->isOk(), "$p is still open on the phone.");
            $this->use($farm);
            $this->assertFalse(Live::has($p));
        }
        $this->getJson('/api/v1/live/nonsense')->assertNotFound();
        // Workers do not see the money section, on the phone either.
        Subscription::where('farm_id', $farm->id)->first()->update(['features' => null]);
        $farm->users()->updateExistingPivot($user->id, ['role' => 'worker']);
        app(Access::class)->forget();
        $this->assertFalse($this->getJson('/api/v1/live/rates')->isOk());
    }

    public function test_fields_are_pinned_for_one_farm_only_and_within_the_package(): void
    {
        [$user, $farm] = $this->farm();
        [$other, $second] = $this->farm('other@example.test');
        $this->actingAs($user);
        $this->post('/admin/land/pin', ['part' => 'satellite', 'name' => 'Long acre', 'hectares' => 2])->assertSessionHasErrors('latitude');
        $this->post('/admin/land/pin', ['part' => 'satellite', 'name' => 'Long acre', 'hectares' => 2, 'latitude' => -17.3, 'longitude' => 31.33])->assertRedirect()->assertSessionHasNoErrors();
        $this->use($farm);
        $plot = Plot::first();
        $this->assertSame([2.0, -17.3], [$plot->hectares, $plot->latitude]);
        $this->get('/admin/satellite')->assertOk()->assertSee('We are getting this for you');

        // Another farm can neither see nor move it.
        $this->actingAs($other)->get('/admin/satellite')->assertOk()->assertDontSee('Long acre');
        $this->post('/admin/land/pin', ['part' => 'soil', 'plot' => $plot->id, 'latitude' => 1, 'longitude' => 1])->assertSessionHasErrors('plot');

        Subscription::where('farm_id', $farm->id)->first()->update(['limits' => ['pins' => 1]]);
        app(Access::class)->forget();
        $this->actingAs($user)->post('/admin/land/pin', ['part' => 'soil', 'name' => 'Hill', 'latitude' => -17.31, 'longitude' => 31.33])->assertSessionHasErrors('limit');
        $this->post('/admin/land/pin', ['part' => 'soil', 'plot' => $plot->id, 'latitude' => -17.32, 'longitude' => 31.33])->assertSessionHasNoErrors();
        $this->post('/admin/land/pin', ['part' => 'soil', 'plot' => $plot->id])->assertSessionHasNoErrors();
        $this->use($farm);
        $this->assertNull(Plot::first()->latitude);
        // Too small to see from space, and said so.
        Plot::first()->update(['latitude' => -17.3, 'longitude' => 31.33, 'hectares' => 0.02]);
        $this->get('/admin/satellite')->assertOk()->assertSee('too small to see from space');
    }
}
