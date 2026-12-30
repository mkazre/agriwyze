<?php

namespace Tests\Feature;

use App\Jobs\FetchWeather;
use App\Models\Cycle;
use App\Models\InsightReport;
use App\Models\Task;
use App\Models\WeatherPoint;
use App\Services\Claude;
use App\Services\Weather\Advice;
use App\Services\Weather\Agro;
use App\Services\Weather\History;
use App\Services\Weather\Weather;
use App\Support\Place;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Forecasts turned into warnings, jobs, watering and planting dates. No test calls the outside world. */
class WeatherTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-01-05 06:00', 'Africa/Harare'));
        Http::preventStrayRequests();
    }

    /** A forecast in the service's own shape. $days: day number => [min, max, rain, damp, wind m/s]. */
    private function raw(array $days = []): array
    {
        $out = [];
        for ($h = 0; $h < 240; $h += $h < 60 ? 1 : 6) {
            $at = now()->startOfHour()->addHours($h);
            [$min, $max, $rain, $rh, $wind] = ($days[(int) today()->diffInDays($at->copy()->startOfDay())] ?? []) + [15, 26, 0, 60, 2];
            $t = $min + ($max - $min) * max(0, sin(($at->hour - 6) / 12 * M_PI));
            $step = $h < 60 ? 1 : 6;
            $out[] = ['time' => $at->copy()->utc()->format('Y-m-d\TH:i:s\Z'), 'data' => ['instant' => ['details' => ['air_temperature' => $t, 'relative_humidity' => $rh, 'wind_speed' => $wind, 'cloud_area_fraction' => 30, 'dew_point_temperature' => $min]]]
                + ($step === 1 ? ['next_1_hours' => ['details' => ['precipitation_amount' => $rain / 24]]] : ['next_6_hours' => ['details' => ['precipitation_amount' => $rain / 4, 'air_temperature_max' => $at->hour === 12 ? $max : $t, 'air_temperature_min' => $at->hour === 0 ? $min : $t]]])];
        }

        return ['geometry' => ['coordinates' => [31.05, -17.85, 1490]], 'properties' => ['timeseries' => $out]];
    }

    /** Twenty years with rain from mid November to March, and a dry winter. */
    private function past(float $thisSeason = 1): array
    {
        $d = ['start' => '2007-01-01', 'rain' => [], 'et0' => [], 'max' => [], 'min' => []];
        for ($c = Carbon::parse('2007-01-01'); $c->lt(today()->subDays(3)); $c->addDay()) {
            $wet = $c->month <= 3 || $c->month === 12 || ($c->month === 11 && $c->day >= 15);
            $d['rain'][] = $wet && $c->dayOfYear % 3 === 0 ? 26 * ($c->gt('2026-07-01') ? $thisSeason : 1) : 0;
            $d['et0'][] = 4.5;
            $d['max'][] = in_array($c->month, [5, 6, 7, 8]) ? 22 : 28;
            $d['min'][] = in_array($c->month, [6, 7]) ? 1 : ($wet ? 16 : 10);
        }

        return $d;
    }

    private function sky($farm, array $days = [], bool $past = false): void
    {
        $farm->update(['region' => 'Harare']);
        WeatherPoint::updateOrCreate(['key' => $farm->weather_key], ['forecast' => $this->raw($days), 'forecast_at' => now(), 'expires_at' => now()->addHour(), 'history' => $past ? $this->past() : null, 'history_at' => now()]);
        $this->app->forgetScopedInstances();
        $this->use($farm);
    }

    private function start($user, string $type, array $more = []): Cycle
    {
        $this->actingAs($user)->post('/admin/cycles', $more + ['enterprise' => $type, 'name' => ucfirst($type), 'started_on' => today()->toDateString(), 'quantity' => 100, 'hectares' => 1])->assertSessionHasNoErrors();

        return Cycle::withoutGlobalScopes()->latest('id')->first();
    }

    public function test_formulas_match_published_examples(): void
    {
        // FAO paper 56, example 18: Brussels, 6 July.
        $this->assertEqualsWithDelta(3.88, Agro::et0(21.5, 12.3, 1.409, 2.078, 22.07, 100, 50.8, 187), 0.05);
        // FAO paper 56, example 8: 20 degrees south, 3 September.
        $this->assertEqualsWithDelta(32.2, Agro::sun(-20, 246), 0.1);
        $this->assertEqualsWithDelta(78.3, Agro::thi(30, 50), 0.2);
        $crop = config('weather.crops.maize');
        $wet = Agro::season($crop, 130, array_fill(0, 130, 8), array_fill(0, 130, 5));
        $dry = Agro::season($crop, 130, array_fill(0, 130, 0), array_fill(0, 130, 5));
        $this->assertGreaterThan(0.95, $wet['share']);
        $this->assertLessThan(0.2, $dry['share']);
        $this->assertGreaterThan(300, $dry['water']);
    }

    public function test_a_typed_place_becomes_a_rounded_point_without_asking_anyone(): void
    {
        $this->assertSame('-17.80,31.35', Place::point('Goromonzi')['key']);
        $this->assertSame('Marondera', Place::point('near Marondera, Mashonaland East')['name']);
        $this->assertSame('Gauteng, South Africa', Place::point('Gauteng')['name']);
        $this->assertSame('-18.10,31.15', Place::point('My farm', 'ZW', -18.1187, 31.1423)['key'], 'Coordinates are rounded to about 5 km.');
        $this->assertNull(Place::point('Zzzz'));
        foreach (config('places.districts') as $names) {
            foreach ($names as $n) {
                $this->assertNotNull(Place::point($n), $n);
            }
        }
    }

    public function test_a_cold_night_puts_warm_the_chicks_on_the_list_and_takes_it_off_again(): void
    {
        [$user, $farm] = $this->farm();
        $broilers = $this->start($user, 'broilers');
        $this->start($user, 'dairy');
        $this->sky($farm, [2 => [8, 20, 0, 70, 2]]);
        $this->get('/admin')->assertOk()->assertSee('Keep the young broilers warm tonight')->assertSee('What the week means for your farm');
        $this->use($farm);
        $t = Task::whereNotNull('weather_key')->get();
        $this->assertSame(['cold:broilers:2027-01-06'], $t->pluck('weather_key')->all(), 'The evening before, and only for animals this night can harm.');
        $this->assertSame([$broilers->id, 'high'], [$t[0]->cycle_id, $t[0]->priority]);
        $this->assertStringContainsString('8 °C', $t[0]->instructions);

        // Colder still, on the same night: rewritten, not doubled.
        $this->sky($farm, [2 => [5, 20, 0, 70, 2]]);
        app(Advice::class)->sync();
        $this->assertStringContainsString('5 °C', Task::whereNotNull('weather_key')->sole()->instructions);

        // Ticked: never asked again.
        $this->post('/admin/tasks/'.$t[0]->id.'/done')->assertRedirect();
        $this->sky($farm, [2 => [5, 20, 0, 70, 2]]);
        app(Advice::class)->sync();
        $this->assertSame(0, Task::whereNotNull('weather_key')->whereNull('completed_at')->count());

        // Another cold night comes into view and then goes away.
        $this->sky($farm, [6 => [8, 20, 0, 70, 2]]);
        app(Advice::class)->sync();
        $this->assertSame('2027-01-10', Task::whereNotNull('weather_key')->whereNull('completed_at')->sole()->due_on->toDateString());
        $this->sky($farm);
        app(Advice::class)->sync();
        $this->assertSame(0, Task::whereNotNull('weather_key')->whereNull('completed_at')->count());
    }

    public function test_heat_rain_and_frost_reach_only_what_they_can_harm(): void
    {
        [$user, $farm] = $this->farm();
        foreach (['layers' => ['start_age' => 200], 'goats' => [], 'tomatoes' => [], 'cabbage' => []] as $type => $more) {
            $this->start($user, $type, $more);
        }
        $this->sky($farm, [1 => [20, 36, 0, 40, 2], 4 => [16, 22, 70, 96, 3], 5 => [16, 22, 5, 96, 3], 8 => [2, 20, 0, 60, 1]]);
        $board = collect(app(Advice::class)->board())->keyBy('enterprise')->map(fn ($r) => collect($r['days'])->pluck('type')->all());
        $this->assertSame('heat', $board['layers'][1]);
        $this->assertSame('wet', $board['goats'][4]);
        $this->assertSame('wet', $board['tomatoes'][4]);
        $this->assertSame('disease', $board['tomatoes'][5]);
        $this->assertSame('frost', $board['tomatoes'][8]);
        $this->assertSame('ok', $board['cabbage'][8], 'Cabbage stands a light frost.');
        $this->assertSame('cold', $board['layers'][8], 'Grown hens feel a cold night too.');
        foreach (app(Advice::class)->jobs() as $j) {
            $this->assertDoesNotMatchRegularExpression('/:(name|fact)/', $j['title'].$j['why']);
            $this->assertNotNull(\App\Support\Help::find($j['title']), $j['title']);
            $this->assertFalse($j['due']->isPast() && ! $j['due']->isToday());
        }
        $this->get('/admin/weather')->assertOk()->assertSee('Spray clock')->assertSee('Leaf disease');
        $this->get('/admin/insights?theme=weather')->assertOk()->assertSee('keep the layers cool');
    }

    public function test_every_job_text_is_complete_for_every_enterprise(): void
    {
        $lost = [];
        foreach (config('weather_jobs') as $type => $kinds) {
            foreach ($kinds as $kind => $t) {
                $this->assertGreaterThanOrEqual(3, count($t[2]), "{$type} {$kind}");
                \App\Support\Help::find(__($t[0], ['name' => 'goats'])) || $lost[] = $t[0];
                $this->assertDoesNotMatchRegularExpression('/\d+ ?(ml|mg)\b/', implode(' ', $t[2]), 'Doses never come from here.');
            }
        }
        $this->assertSame([], $lost, 'Every job has its help topic.');
        foreach (config('enterprises.types') as $k => $t) {
            $this->assertTrue($t['engine'] !== 'crop' || count(config("weather.crops.{$k}") ?? []) === 7, $k);
        }
    }

    public function test_spray_jobs_say_when_the_weather_is_right(): void
    {
        [$user, $farm] = $this->farm();
        $this->start($user, 'tomatoes');
        $this->sky($farm, [0 => [18, 24, 50, 95, 6], 1 => [16, 26, 0, 60, 2]]);
        $a = app(Advice::class);
        $this->assertStringContainsString('Not good weather for spraying today. Better: tomorrow', $a->hint('spray', today()));
        $this->assertStringContainsString('washes it off', $a->hint('dip', today()));
        $this->assertStringContainsString('washes away', $a->hint('fertiliser', today()));
        $this->assertNull($a->hint('vaccine', today()));
        $this->sky($farm, [1 => [16, 26, 0, 60, 9]]);
        $this->assertFalse(collect(app(Weather::class)->forecast()->spray())->contains(fn ($b) => $b['from']->isTomorrow()), 'Too windy.');
    }

    public function test_twenty_years_say_when_to_plant_and_what_a_field_may_give(): void
    {
        [$user, $farm] = $this->farm();
        $this->start($user, 'maize', ['started_on' => today()->subDays(40)->toDateString(), 'target_price' => 0.3]);
        $this->sky($farm, [], true);
        $h = app(Weather::class)->history();
        $this->assertContains($h->firstMonth(), [6, 7, 8]);
        $this->assertSame(11, $h->rains()['usual']->month);
        $this->assertEqualsWithDelta(100, $h->soFar()['percent'], 12);
        $p = app(Advice::class)->planting('maize');
        $this->assertContains($p['best']['month'], [11, 12]);
        $this->assertGreaterThan(collect($p['dates'])->firstWhere('month', 5)['share'] + 0.4, $p['best']['share']);
        $o = app(Advice::class)->outlook()[0];
        $this->assertTrue($o['bad'] <= $o['share'] && $o['share'] <= $o['good'] && $o['good'] <= $o['full']);
        $this->get('/admin/weather?crop=sorghum')->assertOk()->assertSee('When to plant')->assertSee('harvest to expect on rain alone');
        $this->assertNotContains('wheat', Advice::plantable(), 'Winter crops are watered. Rain alone says nothing about them.');
        $this->assertGreaterThan(0, app(Advice::class)->watering()[0]['use']);

        // With watering, winter crops belong in the cool, dry months, and need real water.
        $w = app(Advice::class)->watered('wheat');
        $this->assertContains($w['best']['month'], [4, 5, 6]);
        $this->assertLessThan($w['best']['score'], collect($w['dates'])->firstWhere('month', 11)['score']);
        $this->assertGreaterThan(200, $w['best']['water']);
        foreach (Advice::growable() as $k) {
            $this->assertNotEmpty(app(Advice::class)->watered($k)['good'], $k);
            $this->get("/admin/weather?crop={$k}&water=1")->assertOk()->assertSee('Water to give in all');
        }
        $this->assertSame([], array_diff(array_keys(array_filter(config('enterprises.types'), fn ($t, $k) => $t['engine'] === 'crop' && $t['days'], ARRAY_FILTER_USE_BOTH)), Advice::growable()), 'No crop with a season is left out.');
        $this->get('/admin/weather?crop=wheat')->assertOk()->assertSee('needs watering')->assertDontSee('On rain alone</a>', false);
        $this->assertSame([], array_diff(array_column([...app(Advice::class)->watered('tobacco')['good'], ...app(Advice::class)->planting('tobacco')['good']], 'month'), [9, 10, 11, 12]), 'Never outside the official season.');
        // Frost puts a tender crop off the cold months, however well it is watered.
        $this->assertNotContains($t = app(Advice::class)->watered('tomatoes')['best']['month'], [5, 6, 7], (string) $t);
    }

    public function test_only_a_rounded_point_and_our_contact_leave_the_building(): void
    {
        config(['weather.on' => true, 'weather.contact' => 'us@example.test']);
        $days = [];
        for ($c = today()->subDays(900); $c->lt(today()); $c->addDay()) {
            $days[$c->format('Ymd')] = $c->gt(today()->subDays(4)) ? -999.0 : 3.0;
        }
        Http::fake(['api.met.no/*' => Http::sequence()->push($this->raw(), 200, ['Expires' => now()->addHours(2)->toRfc7231String(), 'Last-Modified' => 'Tue, 05 Jan 2027 03:00:00 GMT'])->push('', 304),
            'power.larc.nasa.gov/*' => Http::response(['geometry' => ['coordinates' => [31.05, -17.85, 1490]], 'properties' => ['parameter' => array_fill_keys(['T2M_MAX', 'T2M_MIN', 'PRECTOTCORR', 'RH2M', 'WS2M', 'ALLSKY_SFC_SW_DWN'], $days)]])]);
        [$user, $farm] = $this->farm('private@example.test');
        $farm->update(['region' => 'Harare', 'latitude' => -17.8292, 'longitude' => 31.0522]);
        $this->actingAs($user)->get('/admin/weather')->assertOk();
        $p = WeatherPoint::sole();
        $this->assertSame('-17.85,31.05', $p->key);
        $this->assertSame(today()->subDays(4)->toDateString(), (new History($p->history))->end->toDateString(), 'Days that are not measured yet are left out.');
        $this->get('/admin')->assertOk();
        Http::assertSentCount(2);
        Http::assertSent(fn ($r) => ! str_contains($r->url(), 'api.met.no') || $r->header('User-Agent')[0] === 'Agriwyze/1.0 us@example.test');
        Http::assertSent(fn ($r) => ! str_contains($r->url(), 'nasa') || ! str_contains(json_encode($r->headers()), 'us@example'));
        Http::assertNotSent(fn ($r) => (bool) preg_match('/private|Farm|17\.829|31\.052/', urldecode($r->url()).json_encode($r->headers())));

        // Later we ask only for what is new, and keep the old when nothing changed.
        $this->travel(3)->hours();
        (new FetchWeather($p->key))->handle();
        Http::assertSent(fn ($r) => $r->hasHeader('If-Modified-Since'));
        $this->assertNotNull($p->fresh()->forecast);
        $this->assertTrue($p->fresh()->expires_at->isFuture());
    }

    public function test_when_the_service_is_down_or_unset_the_farm_carries_on(): void
    {
        [$user, $farm] = $this->farm();
        $farm->update(['region' => 'Harare']);
        $this->actingAs($user)->get('/admin/weather')->assertOk()->assertSee('We are getting the weather for Harare');
        Http::assertNothingSent();
        config(['weather.on' => true, 'weather.contact' => 'us@example.test']);
        Http::fake(['*' => Http::response('', 503)]);
        $this->app->forgetScopedInstances();
        WeatherPoint::query()->update(['tried_at' => null]);
        $this->get('/admin')->assertOk();
        $n = count(Http::recorded());
        $this->get('/admin')->assertOk();
        $this->assertCount($n, Http::recorded(), 'A failing service gets a rest.');
        // A forecast from three days ago is not shown.
        $this->sky($farm, [0 => [2, 40, 90, 99, 9]]);
        WeatherPoint::query()->update(['forecast_at' => now()->subDays(3)]);
        $this->app->forgetScopedInstances();
        $this->use($farm);
        $this->assertNull(app(Weather::class)->forecast());
    }

    public function test_the_ai_plan_knows_the_weather_and_the_farm_and_becomes_jobs(): void
    {
        [$user, $farm] = $this->farm();
        $this->start($user, 'layers', ['start_age' => 200]);
        $fake = new class extends Claude
        {
            public string $asked = '';

            public function __construct() {}

            protected function ask(string $feature, string $system, array $content, ?array $format = null, ?array $turns = null): string
            {
                $this->asked = $content[0]['text'];

                return json_encode(['headline' => 'Heat on Wednesday', 'summary' => 's', 'findings' => [], 'season' => '', 'place' => '', 'plan' => [], 'missing' => [],
                    'days' => [['date' => '2027-01-06', 'job' => 'Buy two more drinkers', 'for' => 'Layers', 'why' => 'Heat is coming.'], ['date' => '1999-01-01', 'job' => 'Wet the roof', 'for' => 'Layers', 'why' => 'Heat.']]]);
            }
        };
        $this->app->instance(Claude::class, $fake);
        $this->post('/admin/insights', ['theme' => 'weather'])->assertSessionHasErrors('theme');
        $this->sky($farm, [1 => [20, 36, 0, 40, 2]]);
        $this->app->instance(Claude::class, $fake);
        $this->post('/admin/insights', ['theme' => 'weather'])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertStringContainsString('20 to 36 °C', $fake->asked);
        $this->assertStringContainsString('keep the layers cool', $fake->asked);
        $this->use($farm);
        $id = InsightReport::sole()->id;
        $this->get("/admin/insights/{$id}")->assertOk()->assertSee('Day by day')->assertSee('Buy two more drinkers');
        $this->post("/admin/insights/{$id}/plan")->assertRedirect();
        $this->use($farm);
        $this->assertSame('2027-01-06', Task::where('title', 'Buy two more drinkers')->sole()->due_on->toDateString());
        $this->assertSame('2027-01-05', Task::where('title', 'Wet the roof')->sole()->due_on->toDateString(), 'A date in the past becomes today.');
    }

    public function test_the_phone_gets_the_same_and_farms_stay_apart(): void
    {
        [$user, $farm] = $this->farm();
        [$other, $theirs] = $this->farm('other@example.test');
        $this->start($user, 'broilers');
        $this->sky($farm, [2 => [8, 20, 0, 70, 2]], true);
        $h = ['Authorization' => 'Bearer '.$user->createToken('t')->plainTextToken, 'Accept' => 'application/json'];
        $this->app['auth']->forgetGuards();
        $r = $this->getJson('/api/v1/bootstrap', $h)->assertOk()->assertJsonPath('weather.ready', true)->assertJsonPath('weather.board.0.days.2.word', 'Cold');
        $this->assertTrue(collect($r['tasks'])->contains(fn ($t) => $t['sky'] && $t['due_on'] === '2027-01-06'));
        $this->getJson('/api/v1/weather?crop=maize', $h)->assertOk()->assertJsonStructure(['chances', 'watering', 'season', 'planting' => ['best', 'kg']]);
        $this->app->forgetScopedInstances();
        $this->use($theirs);
        $this->assertSame(0, Task::whereNotNull('weather_key')->count());
    }

    public function test_every_part_has_its_own_switch_in_a_package(): void
    {
        [$user, $farm] = $this->farm();
        $this->start($user, 'maize', ['started_on' => today()->subDays(40)->toDateString()]);
        $this->start($user, 'broilers');
        $off = function (array $keys) use ($farm) {
            $farm->subscription()->first()->update(['features' => array_fill_keys($keys, false)]);
            $this->sky($farm, [2 => [8, 20, 0, 70, 2]], true);
        };
        $off([]);
        $this->get('/admin/weather')->assertOk()->assertSee('What the weather asks of you')->assertSee('Spray clock')->assertSee('When to plant')->assertSee('Your weather plan by Agriwyze AI');
        $off(['weather.jobs', 'weather.water', 'weather.plant', 'weather.ai']);
        $this->get('/admin/weather')->assertOk()->assertSee('Good and bad days')->assertDontSee('What the weather asks of you')->assertDontSee('Spray clock')->assertDontSee('When to plant')->assertDontSee('Your weather plan by Agriwyze AI');
        $this->use($farm);
        $this->assertSame(0, Task::whereNotNull('weather_key')->whereNull('completed_at')->count(), 'Switched off, the jobs go too.');
        $this->post('/admin/insights', ['theme' => 'weather'])->assertForbidden();
        $off(['weather']);
        $this->get('/admin')->assertOk()->assertDontSee('What the week means for your farm');
        $this->assertNotSame(200, $this->get('/admin/weather')->status());
        $off(['growth', 'place', 'suggest', 'doctor.treat', 'insights.plan']);
        $this->get('/admin')->assertOk();
        $this->assertSame([], \App\Support\Growth::today(Cycle::where('enterprise', 'broilers')->first(), 100));
        $this->post('/admin/m/recipes/suggested', ['key' => 'x']);
        $user->forceFill(['is_super' => true])->save();
        $page = $this->actingAs($user)->get('/platform/packages/new')->assertOk();
        foreach (['weather', 'weather.jobs', 'weather.water', 'weather.plant', 'weather.ai', 'growth', 'place', 'suggest', 'doctor.treat', 'insights.plan', 'health', 'insights', 'builder'] as $k) {
            $page->assertSee('value="'.$k.'"', false);
        }
    }
}
