<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Alert;
use App\Models\AlertRule;
use App\Models\Animal;
use App\Models\Contact;
use App\Models\Cycle;
use App\Models\DailyRecord;
use App\Models\Device;
use App\Models\Diagnosis;
use App\Models\JournalEntry;
use App\Models\Reading;
use App\Models\Task;
use App\Services\Claude;
use App\Services\CycleMetrics;
use App\Services\Doctor;
use App\Services\RationSolver;
use App\Services\Telemetry;
use App\Support\Modules;
use App\Support\Tools;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class PlatformTest extends TestCase
{
    private function token($user): array
    {
        return ['Authorization' => 'Bearer '.$user->createToken('t')->plainTextToken, 'Accept' => 'application/json'];
    }

    public function test_one_farm_can_never_see_or_change_another(): void
    {
        [, $a] = $this->farm('a@example.test');
        $contact = Contact::create(['name' => 'Secret buyer']);
        $cycle = Cycle::create(['enterprise' => 'broilers', 'name' => 'Secret batch', 'started_on' => today(), 'quantity' => 10]);
        $animal = Animal::create(['tag' => 'A1', 'species' => 'cattle']);
        [$bob] = $this->farm('b@example.test');

        $this->actingAs($bob);
        $this->get('/admin/m/contacts')->assertOk()->assertDontSee('Secret buyer');
        $this->get("/admin/m/contacts/{$contact->id}")->assertNotFound();
        $this->post("/admin/m/contacts/{$contact->id}", ['name' => 'x', 'kind' => 'customer', 'terms_days' => 0])->assertNotFound();
        $this->delete("/admin/m/contacts/{$contact->id}")->assertNotFound();
        $this->get("/admin/cycles/{$cycle->id}")->assertNotFound();
        $this->post('/admin/m/animal-events', ['animal_id' => $animal->id, 'date' => today()->toDateString(), 'type' => 'weight', 'value' => 5])->assertSessionHasErrors('animal_id');
        $this->withSession(['farm_id' => $a->id])->get('/admin/m/contacts')->assertDontSee('Secret buyer');
        $this->getJson('/api/v1/bootstrap', $this->token($bob) + ['X-Farm-Id' => $a->id])->assertForbidden();
    }

    public function test_roles_limit_sections(): void
    {
        [$user, $farm] = $this->farm();
        $farm->users()->updateExistingPivot($user->id, ['role' => 'worker']);
        $this->actingAs($user);
        $this->get('/admin')->assertOk()->assertDontSee('Cash on hand');
        $this->get('/admin/finance')->assertForbidden();
        $this->get('/admin/m/contacts')->assertForbidden();
        $this->get('/admin/settings')->assertForbidden();
        $this->get('/admin/m/animals')->assertOk();
    }

    public function test_starting_a_cycle_builds_its_calendar_and_kpis(): void
    {
        [$user] = $this->farm();
        $this->actingAs($user)->post('/admin/cycles', ['enterprise' => 'broilers', 'name' => 'Batch 1', 'started_on' => today()->subDays(20)->toDateString(), 'quantity' => 100])->assertRedirect();
        $cycle = Cycle::firstOrFail();
        $this->assertSame(count(config('enterprises.types.broilers.tasks')), Task::whereNull('programme_item_id')->count());
        $this->assertGreaterThan(0, Task::whereNotNull('programme_item_id')->count());
        $this->post("/admin/cycles/{$cycle->id}/record", ['date' => today()->toDateString(), 'deaths' => 2, 'feed_kg' => 147, 'avg_weight_kg' => 1])->assertSessionHasNoErrors();
        $this->post("/admin/cycles/{$cycle->id}/record", ['date' => today()->toDateString(), 'water_l' => 30])->assertSessionHasNoErrors();
        $this->assertSame(1, DailyRecord::count(), 'Same day updates the same record.');
        $k = app(CycleMetrics::class)->for($cycle)['kpis'];
        $this->assertSame(98, $k['alive']['value']);
        $this->assertSame(2.0, $k['mortality']['value']);
        $this->assertSame(1.5, $k['fcr']['value']);
        $this->assertSame(round(98 / 100 * 100 * 1 / (20 * 1.5) * 100), $k['epef']['value']);
    }

    public function test_feed_conversion_uses_feed_and_birds_on_the_day_of_the_last_weighing(): void
    {
        [$user] = $this->farm();
        $this->actingAs($user)->post('/admin/cycles', ['enterprise' => 'broilers', 'name' => 'Batch 1', 'started_on' => today()->subDays(30)->toDateString(), 'quantity' => 100])->assertRedirect();
        $cycle = Cycle::firstOrFail();
        DailyRecord::create(['cycle_id' => $cycle->id, 'date' => today()->subDays(10), 'deaths' => 0, 'feed_kg' => 150, 'avg_weight_kg' => 1]);
        DailyRecord::create(['cycle_id' => $cycle->id, 'date' => today(), 'deaths' => 5, 'feed_kg' => 150]);
        $k = app(CycleMetrics::class)->for($cycle)['kpis'];
        $this->assertSame(1.5, $k['fcr']['value']);
        $this->assertSame(round(100 * 1 / (20 * 1.5) * 100), $k['epef']['value']);
        $this->assertSame('warning', $k['weight']['state'], 'An old weight asks for a new weighing.');
        $this->assertNull($k['unit_cost']['state'] ?? null);
    }

    public function test_today_means_today_in_zimbabwe(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2027-01-02 22:30', 'UTC'));
        $this->assertSame('2027-01-03', today()->toDateString());
    }

    public function test_every_enterprise_and_module_page_opens(): void
    {
        [$user] = $this->farm();
        $this->actingAs($user);
        foreach (array_keys(config('enterprises.types')) as $type) {
            $cycle = Cycle::create(['enterprise' => $type, 'name' => "My {$type}", 'started_on' => today()->subDays(10), 'quantity' => 10, 'hectares' => 1]);
            app(CycleMetrics::class)->schedule($cycle);
            DailyRecord::create(['cycle_id' => $cycle->id, 'date' => today(), 'feed_kg' => 5, 'eggs' => 8, 'milk_l' => 40, 'avg_weight_kg' => 1, 'rain_mm' => 3]);
            $this->get("/admin/enterprises/{$type}")->assertOk();
            $this->get("/admin/cycles/{$cycle->id}")->assertOk()->assertSee("My {$type}");
        }
        foreach (array_keys(Modules::all()) as $key) {
            $this->get("/admin/m/{$key}")->assertOk();
            $this->get("/admin/m/{$key}/new")->assertOk();
            $this->get("/admin/m/{$key}/export")->assertOk();
        }
    }

    public function test_every_other_page_and_report_opens(): void
    {
        [$user] = $this->farm();
        foreach (['/', '/features', '/login', '/register', '/calculators', '/packages', '/store', '/information'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->actingAs($user);
        foreach (['', '/enterprises', '/doctor', '/advisor', '/stock', '/ration', '/tools', '/devices', '/settings', '/finance', '/finance/invoices/sale', '/finance/invoices/purchase/new', '/finance/journal', '/finance/reconcile', '/finance/assets'] as $url) {
            $this->get('/admin'.$url)->assertOk();
        }
        foreach (['profit-and-loss', 'balance-sheet', 'cash-flow', 'trial-balance', 'enterprise-margins', 'receivables', 'payables', 'vat', 'general-ledger'] as $r) {
            $this->get("/admin/finance/reports/{$r}")->assertOk();
        }
        foreach (array_keys(Tools::all()) as $t) {
            $this->get("/admin/tools/{$t}")->assertOk();
            $this->assertNotEmpty(Tools::run($t, []));
            $this->assertNotEmpty(Tools::run($t, array_fill_keys(array_column(Tools::all()[$t]['inputs'], 0), 0)), "{$t} must survive zeros");
        }
    }

    public function test_invoice_screens_work_end_to_end(): void
    {
        [$user] = $this->farm();
        $this->actingAs($user);
        $contact = Contact::create(['name' => 'Buyer', 'kind' => 'customer']);
        $id = fn ($code) => Account::where('code', $code)->value('id');
        $this->post('/admin/finance/invoices/sale', ['contact_id' => $contact->id, 'date' => today()->toDateString(), 'due_on' => today()->toDateString(), 'currency' => 'USD', 'exchange_rate' => 1, 'lines' => [['description' => 'Eggs', 'quantity' => 10, 'unit_price' => 4, 'account_id' => $id('4030')], ['description' => '']]])->assertSessionHasNoErrors()->assertRedirect();
        $this->post('/admin/finance/invoice/1/post')->assertSessionHasNoErrors();
        $this->post('/admin/finance/invoice/1/pay', ['date' => today()->toDateString(), 'amount' => 40, 'cash_id' => $id('4030')])->assertSessionHasErrors('cash_id');
        $this->post('/admin/finance/invoice/1/pay', ['date' => today()->toDateString(), 'amount' => 40, 'cash_id' => $id('1000')])->assertSessionHasNoErrors();
        $this->get('/admin/finance/invoice/1')->assertOk()->assertSee('Paid');
        $this->get('/admin/finance')->assertOk()->assertSee('40.00');
        $line = \App\Models\JournalLine::where('account_id', $id('1000'))->first();
        $this->post('/admin/finance/reconcile?account='.$id('1000'), ['statement_date' => today()->toDateString(), 'statement_balance' => 39, 'lines' => [$line->id]])->assertSessionHasErrors();
        $this->post('/admin/finance/reconcile?account='.$id('1000'), ['statement_date' => today()->toDateString(), 'statement_balance' => 40, 'lines' => [$line->id]])->assertSessionHasNoErrors();
        $this->assertNotNull($line->fresh()->reconciled_on);
    }

    public function test_offline_sync_never_records_twice_and_reports_each_action(): void
    {
        [$user] = $this->farm();
        $cycle = Cycle::create(['enterprise' => 'layers', 'name' => 'Flock', 'started_on' => today()->subDays(5), 'quantity' => 50]);
        $id = fn ($code) => Account::where('code', $code)->value('id');
        $actions = [
            ['uuid' => (string) Str::uuid(), 'type' => 'money', 'data' => ['direction' => 'out', 'date' => today()->toDateString(), 'account_id' => $id('5000'), 'cash_id' => $id('1000'), 'amount' => 12.5, 'memo' => 'Feed', 'cycle_id' => $cycle->id]],
            ['uuid' => (string) Str::uuid(), 'type' => 'record', 'data' => ['cycle_id' => $cycle->id, 'date' => today()->toDateString(), 'eggs' => 40]],
            ['uuid' => (string) Str::uuid(), 'type' => 'record', 'data' => ['cycle_id' => 9999, 'date' => today()->toDateString()]],
        ];
        $h = $this->token($user);
        foreach ([1, 2] as $_) {
            $r = $this->postJson('/api/v1/sync', ['actions' => $actions], $h)->assertOk()->json('results');
            $this->assertSame([true, true, false], array_column($r, 'ok'));
        }
        $this->assertSame(1, JournalEntry::count());
        $this->assertSame(1, DailyRecord::count());
        $this->getJson('/api/v1/bootstrap', $h)->assertOk()->assertJsonPath('money.cost', 12.5)->assertJsonPath('cycles.0.name', 'Flock');
    }

    public function test_decoders_match_the_manufacturers_examples(): void
    {
        $t = app(Telemetry::class);
        // NBL-S-TMC-7 manual, section "The device returns the data frame".
        $this->assertEquals(['soil_temperature' => 27.6, 'soil_moisture' => 32.6, 'ec' => 75, 'nitrogen' => 8, 'phosphorus' => 8, 'potassium' => 21, 'ph' => 7.22], $t->decode('zoko_soil7', hex2bin('01140146004B02D2000800080015')));
        // DFRobot SEN0604 wiki example, including a negative temperature.
        $this->assertEquals(['soil_moisture' => 65.8, 'soil_temperature' => -10.1, 'ec' => 1000, 'ph' => 5.6], $t->decode('dfrobot_soil4', hex2bin('0292FF9B03E80038')));
        // Dragino LSE01 documentation values.
        $this->assertEquals(['battery' => 2.885, 'soil_moisture' => 15.0, 'soil_temperature' => 2.61, 'ec' => 200], $t->decode('dragino_lse01', hex2bin('0B45000005DC010500C800')));
        $this->assertSame(['battery' => 2.885], $t->decode('dragino_lse01', hex2bin('0B45000005DC010500C880')), 'Calibration frames are not readings.');
    }

    public function test_device_webhook_checks_key_flags_bad_data_and_alerts_once(): void
    {
        [$user] = $this->farm();
        $server = Device::create(['name' => 'TTS', 'profile' => 'network_server', 'key_hash' => hash('sha256', 'secret')]);
        $probe = Device::create(['name' => 'Block A probe', 'profile' => 'zoko_soil7', 'external_id' => 'A84041000181C061']);
        AlertRule::create(['device_id' => $probe->id, 'metric' => 'soil_moisture', 'operator' => 'lt', 'threshold' => 40]);
        $body = ['end_device_ids' => ['dev_eui' => 'a84041000181c061'], 'uplink_message' => ['session_key_id' => 's', 'f_cnt' => 1, 'frm_payload' => base64_encode(hex2bin('01140146004B02D2000800080015')), 'received_at' => now()->toIso8601String()]];
        $url = "/api/v1/ingest/{$server->id}";
        $this->postJson($url, $body)->assertUnauthorized();
        $this->postJson($url, $body, ['X-Device-Key' => 'wrong'])->assertUnauthorized();
        $this->postJson($url, $body, ['X-Device-Key' => 'secret'])->assertOk()->assertJson(['stored' => 7]);
        $this->postJson($url, $body, ['X-Device-Key' => 'secret'])->assertOk();
        $this->assertSame(7, Reading::count(), 'A repeated webhook is stored once.');
        $this->assertSame('indicative', Reading::where('metric', 'nitrogen')->value('quality'));
        $this->assertSame(1, Alert::count());
        app(Telemetry::class)->store($probe, ['soil_moisture' => 6553.5]);
        $this->assertSame('suspect', Reading::latest('id')->value('quality'));
        $this->assertSame(1, Alert::count());
    }

    private function scanAnswer(array $change = []): array
    {
        return $change + ['image_quality' => 'good', 'retake_advice' => '', 'observed' => ['Drooling'], 'diagnosis' => 'Mouth ulcer', 'cause_type' => 'infection', 'confidence' => 70, 'severity' => 'moderate', 'urgency' => 'today', 'explanation' => 'x', 'alternatives' => [['name' => 'Foot-and-mouth disease', 'how_to_tell' => 'Check feet']], 'actions_now' => ['Isolate'], 'actions_today' => [], 'actions_week' => [], 'treatments' => [], 'confirm_with' => 'Vet', 'contagious' => true, 'notifiable' => false, 'call_professional' => false, 'human_risk' => '', 'money_impact' => '', 'prevention' => [], 'questions' => [], 'rescan_days' => 3, 'progress' => ''];
    }

    public function test_doctor_scan_runs_and_reportable_disease_always_escalates(): void
    {
        Storage::fake();
        [$user] = $this->farm();
        $fake = new class($this->scanAnswer()) extends Claude
        {
            public array $seen = [];

            public function __construct(private array $answer) {}

            public function json(string $feature, string $system, array $content, array $schema): array
            {
                $this->seen = $content;

                return $this->answer;
            }
        };
        $this->app->instance(Claude::class, $fake);
        $uuid = (string) Str::uuid();
        $send = fn () => $this->post('/api/v1/scans', ['uuid' => $uuid, 'subject' => 'animal', 'species' => 'cattle', 'photos' => [UploadedFile::fake()->image('a.jpg', 300, 300)]], $this->token($user));
        $send()->assertStatus(202);
        $send()->assertStatus(202);
        $this->assertSame(1, Diagnosis::count());
        $scan = Diagnosis::first();
        $this->assertSame('done', $scan->status);
        $this->assertTrue($scan->result['notifiable'], 'Foot-and-mouth among the alternatives must escalate.');
        $this->assertSame('emergency', $scan->result['urgency']);
        $this->assertSame(1, Alert::count());
        $this->assertSame('image/webp', $fake->seen[0]['source']['mediaType']);
        $this->actingAs($user)->get("/admin/doctor/{$scan->id}")->assertOk()->assertSee('Mouth ulcer');
        $this->get("/admin/doctor/{$scan->id}/photo/0")->assertOk();
    }

    public function test_doctor_fails_honestly_without_a_key(): void
    {
        Storage::fake();
        config(['services.anthropic.key' => null]);
        [$user] = $this->farm();
        $this->actingAs($user)->post('/admin/doctor', ['subject' => 'plant', 'species' => 'Maize', 'photos' => [UploadedFile::fake()->image('a.png')]])->assertRedirect();
        $scan = Diagnosis::firstOrFail();
        $this->assertSame('failed', $scan->status);
        $this->assertNull($scan->result);
        $this->assertStringContainsString('not set up', $scan->error);
    }

    public function test_safety_rules_cap_confidence_on_poor_photos(): void
    {
        $r = app(Doctor::class)->applySafety($this->scanAnswer(['image_quality' => 'retake', 'confidence' => 95, 'alternatives' => []]));
        $this->assertSame(30, $r['confidence']);
        $this->assertTrue($r['call_professional']);
    }

    public function test_ration_optimiser_finds_the_known_cheapest_mix(): void
    {
        $s = new RationSolver;
        // 18% protein from 8% and 44%: 27.78% soya by hand.
        $r = $s->solve([['name' => 'Maize', 'price' => 0.3, 'nutrients' => ['CP' => 8]], ['name' => 'Soya', 'price' => 0.6, 'nutrients' => ['CP' => 44]]], ['CP' => ['min' => 18]]);
        $this->assertEqualsWithDelta(72.22, $r['mix'][0]['percent'], 0.01);
        $this->assertEqualsWithDelta(0.3833, $r['cost'], 0.0001);
        $this->assertNull($s->solve([['name' => 'Maize', 'price' => 0.3, 'nutrients' => ['CP' => 8]]], ['CP' => ['min' => 18]]));
        foreach (config('feeds.targets') as $name => $t) {
            $r = $s->solve(config('feeds.ingredients'), $t['needs']);
            $this->assertNotNull($r, "{$name} must be solvable with the default ingredients");
            $this->assertEqualsWithDelta(100, array_sum(array_column($r['mix'], 'percent')), 0.05);
            foreach ($t['needs'] as $n => $limit) {
                $this->assertGreaterThanOrEqual(($limit['min'] ?? 0) - 0.01, $r['nutrients'][$n]);
                $this->assertLessThanOrEqual(($limit['max'] ?? INF) + 0.01, $r['nutrients'][$n]);
            }
        }
    }

    public function test_passport_is_private_until_switched_on_and_never_shows_money(): void
    {
        [$user] = $this->farm();
        $cycle = Cycle::create(['enterprise' => 'tomatoes', 'name' => 'Block T', 'started_on' => today(), 'hectares' => 1, 'target_price' => 7.77]);
        $this->get("/p/{$cycle->passport_code}")->assertNotFound();
        $this->actingAs($user)->post("/admin/cycles/{$cycle->id}", ['passport_public' => 1]);
        $this->get("/p/{$cycle->passport_code}")->assertOk()->assertSee('Block T')->assertDontSee('7.77');
    }
}
