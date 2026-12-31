<?php

namespace Tests\Feature;

use App\Models;
use App\Models\Cycle;
use App\Models\Design;
use App\Models\Diagnosis;
use App\Models\ProgrammeItem;
use App\Models\Task;
use App\Models\Treatment;
use App\Services\Claude;
use App\Services\Doctor;
use App\Services\Programme;
use App\Support\Medicine;
use App\Support\Place;
use Tests\TestCase;

/** Treatments planned for the farmer, doses, insights and the farm builder. */
class GuidedFarmTest extends TestCase
{
    private function token($user): array
    {
        return ['Authorization' => 'Bearer '.$user->createToken('t')->plainTextToken, 'Accept' => 'application/json'];
    }

    private function start($user, string $type, array $more = [])
    {
        $this->actingAs($user)->post('/admin/cycles', $more + ['enterprise' => $type, 'name' => ucfirst($type), 'started_on' => today()->toDateString(), 'quantity' => 100, 'hectares' => 1])->assertSessionHasNoErrors()->assertRedirect();

        return Cycle::latest('id')->first();
    }

    public function test_goats_and_layers_get_their_treatments_without_typing_anything(): void
    {
        [$user, $farm] = $this->farm();
        $farm->update(['enterprises' => ['pigs']]);
        $goats = $this->start($user, 'goats');
        $layers = $this->start($user, 'layers');
        $this->use($farm);
        foreach ([$goats, $layers] as $c) {
            $lines = ProgrammeItem::where('cycle_id', $c->id)->get();
            $this->assertSame(count(config("health.{$c->enterprise}")), $lines->count());
            foreach ($lines->where('state', 'on') as $i) {
                $this->assertLessThanOrEqual(1, Task::where('programme_item_id', $i->id)->whereNull('completed_at')->count());
            }
        }
        $this->get('/admin/health')->assertOk()->assertSee('Newcastle')->assertSee('worms')->assertSee('Pigs: what is coming')->assertSee('Have ready for 30 days');
        foreach (ProgrammeItem::all() as $i) {
            $this->get("/admin/health/{$i->id}")->assertOk();
        }
        $this->get('/admin')->assertOk()->assertSee('Your jobs');
        $this->get("/admin/cycles/{$layers->id}")->assertOk()->assertSee('Expected today');
    }

    public function test_every_medicine_works_out_a_dose_for_every_line_it_is_used_on(): void
    {
        foreach (config('health') as $e => $lines) {
            foreach ($lines as $l) {
                foreach ($l[2] as $k) {
                    $w = Medicine::work($k, $e, ['heads' => 100, 'kg' => 30, 'hectares' => 1.0, 'water' => 1]);
                    $this->assertNotNull($w, "{$k} for {$e}");
                    $this->assertNotSame('', $w['rate']);
                    $this->assertDoesNotMatchRegularExpression('/(^| )0 (ml|g|mg|kg|litres|doses)/', $w['rate'].' '.$w['total'], "{$k} for {$e}");
                    $this->assertStringStartsWith($w['meat'] || $w['milk'] === null && Medicine::gives($e) ? 'Wait' : ($w['milk'] ? 'Wait' : 'No waiting'), $w['wait']);
                }
            }
        }
    }

    public function test_ticking_a_dose_records_it_blocks_the_sale_and_plans_the_next(): void
    {
        [$user, $farm] = $this->farm();
        $c = $this->start($user, 'goats');
        $this->use($farm);
        $i = ProgrammeItem::where('cycle_id', $c->id)->where('state', 'on')->get()->first(fn ($i) => $i->every && $i->uses && Medicine::work($i->uses[0], 'goats')['meat'] > 0);
        $task = Task::where('programme_item_id', $i->id)->firstOrFail();
        $this->post("/admin/tasks/{$task->id}/done", ['outcome' => 'done'])->assertSessionHasNoErrors();
        $t = Treatment::where('task_id', $task->id)->firstOrFail();
        $this->assertGreaterThan(0, $t->withdrawal_days);
        $this->assertNotEmpty($t->dose);
        $next = Task::where('programme_item_id', $i->id)->whereNull('completed_at')->first();
        $this->assertTrue(! $next || $next->due_on->gt(today()));
        $this->get("/admin/cycles/{$c->id}")->assertSee('Do not slaughter or sell for meat yet');
        // A mistake can be taken back, with everything it wrote.
        $this->post("/admin/tasks/{$task->id}/done")->assertSessionHasNoErrors();
        $this->assertSame(0, Treatment::count());
        $this->assertSame(1, Task::where('programme_item_id', $i->id)->whereNull('completed_at')->count());
        // Looking and finding nothing writes no treatment.
        $check = Task::whereHas('item', fn ($q) => $q->where('mode', 'check'))->whereNull('completed_at')->firstOrFail();
        $this->post("/admin/tasks/{$check->id}/done", ['outcome' => 'clear']);
        $this->assertSame(0, Treatment::count());
    }

    public function test_the_farmer_can_change_switch_off_and_add_lines(): void
    {
        [$user, $farm] = $this->farm();
        $c = $this->start($user, 'layers');
        $this->use($farm);
        $i = ProgrammeItem::where('state', 'on')->where('mode', 'do')->firstOrFail();
        $this->post("/admin/health/{$i->id}", ['product' => 'My own brand', 'dose' => '3 ml each', 'wait_days' => 9])->assertSessionHasNoErrors();
        $task = Task::where('programme_item_id', $i->id)->whereNull('completed_at')->firstOrFail();
        $this->assertStringContainsString('My own brand: 3 ml each', $task->instructions);
        $this->post("/admin/tasks/{$task->id}/done", ['outcome' => 'done']);
        $this->assertSame([9, 'My own brand'], [Treatment::first()->withdrawal_days, Treatment::first()->product]);
        $j = ProgrammeItem::where('state', 'on')->where('id', '!=', $i->id)->firstOrFail();
        $this->post("/admin/health/{$j->id}", ['do' => 'off']);
        $this->assertSame(0, Task::where('programme_item_id', $j->id)->whereNull('completed_at')->count());
        $this->post('/admin/health', ['cycle_id' => $c->id, 'title' => 'Garlic water', 'starts_on' => today()->toDateString(), 'every' => 7])->assertSessionHasNoErrors();
        $this->assertSame(1, Task::where('title', 'Garlic water')->count());
        [$bob] = $this->farm('bob@example.test');
        $this->actingAs($bob)->get("/admin/health/{$i->id}")->assertNotFound();
        $this->post("/admin/health/{$i->id}", ['do' => 'off'])->assertNotFound();
        $this->post("/admin/tasks/{$task->id}/done")->assertNotFound();
    }

    public function test_animals_that_come_older_are_asked_about_what_is_past(): void
    {
        [$user, $farm] = $this->farm();
        $this->start($user, 'layers', ['start_age' => 140]);
        $this->use($farm);
        $past = ProgrammeItem::where('state', 'past')->get();
        $this->assertGreaterThan(2, $past->count());
        $this->assertNotContains('gumboro', $past->pluck('key'), 'Too old for it, so we do not ask.');
        $this->assertSame($past->count(), $past->pluck('uses.0')->unique()->count(), 'One question for each vaccine.');
        $this->get('/admin/health')->assertSee('Did you already do these?');
        $this->post("/admin/health/{$past[0]->id}", ['do' => 'past-now']);
        $this->assertTrue(Task::where('programme_item_id', $past[0]->id)->firstOrFail()->due_on->isToday());
        $this->post("/admin/health/{$past[1]->id}", ['do' => 'past-done']);
        $this->assertSame('on', $past[1]->fresh()->state);
        $this->post('/admin/health', ['do' => 'past-all'])->assertSessionHasNoErrors();
        $this->assertSame(0, ProgrammeItem::where('state', 'past')->count());
    }

    public function test_batches_from_before_get_a_programme_in_the_daily_run(): void
    {
        [, $farm] = $this->farm();
        $this->use($farm);
        $c = Cycle::create(['enterprise' => 'maize', 'name' => 'Old field', 'started_on' => today()->subDays(20), 'hectares' => 1, 'status' => 'active']);
        app(Programme::class)->readyAll();
        app(Programme::class)->readyAll();
        $this->use($farm);
        $this->assertEqualsCanonicalizing(collect(config('health.maize'))->pluck(0)->reject(fn ($k) => in_array($k, ['lime', 'basal']))->values()->all(), ProgrammeItem::where('cycle_id', $c->id)->pluck('key')->all(), 'What is too late for this field is left out.');
    }

    public function test_a_missed_yearly_vaccine_is_asked_about_and_gets_its_second_dose(): void
    {
        $this->travelTo('2026-12-10');
        [$user, $farm] = $this->farm();
        $this->start($user, 'goats');
        $this->use($farm);
        $i = ProgrammeItem::where('key', 'clostridial')->firstOrFail();
        $this->assertSame(['past', '2026-08-01'], [$i->state, $i->starts_on->toDateString()]);
        $this->postJson("/admin/health/{$i->id}", ['do' => 'past-now']);
        $due = fn () => Task::where('programme_item_id', $i->id)->whereNull('completed_at')->sole();
        $this->assertSame('2026-12-10', $due()->due_on->toDateString());
        $this->post('/admin/tasks/'.$due()->id.'/done');
        $this->assertSame('2027-01-07', $due()->due_on->toDateString());
        $this->assertStringContainsString('second dose', $due()->instructions);
        $this->travelTo('2027-01-07'); // the free trial is over by now, so not through the page
        app(Programme::class)->complete($due());
        $this->assertSame('2027-08-01', $due()->due_on->toDateString());
        $this->assertSame(2, Treatment::count());
    }

    public function test_the_phone_can_answer_what_was_done_before(): void
    {
        $this->travelTo('2026-12-10');
        [$user, $farm] = $this->farm();
        $this->start($user, 'goats');
        $this->use($farm);
        $i = ProgrammeItem::where('state', 'past')->firstOrFail();
        \Laravel\Sanctum\Sanctum::actingAs($user);
        $this->postJson("/api/v1/health/{$i->id}", ['do' => 'reset'], ['X-Farm' => (string) $farm->id])->assertStatus(422);
        $this->postJson("/api/v1/health/{$i->id}", ['do' => 'past-done'], ['X-Farm' => (string) $farm->id])->assertOk()->assertJsonStructure(['message']);
        $this->assertSame('2027-08-01', Task::where('programme_item_id', $i->id)->sole()->due_on->toDateString());
    }

    public function test_what_may_never_be_in_an_egg_is_never_offered_for_layers(): void
    {
        $this->assertNull(Medicine::dose('toltrazuril', 'layers'));
        $this->assertNotNull(Medicine::dose('toltrazuril', 'broilers'));
        $this->assertStringContainsString('eggs', Medicine::work('toltrazuril', 'roadrunners')['wait']);
        foreach (config('health.layers') as $line) {
            foreach ($line[2] as $k) {
                $this->assertNotNull(Medicine::dose($k, 'layers'), $k);
            }
        }
    }

    public function test_the_doctor_gives_our_dose_and_never_the_models(): void
    {
        [$user, $farm] = $this->farm();
        $c = $this->start($user, 'broilers');
        $this->use($farm);
        $t = fn ($k) => ['medicine' => $k, 'name' => 'Give 900 ml', 'active_ingredient' => 'x', 'how' => 'If blood is in the droppings.', 'needs_vet' => false, 'relative_cost' => 'low'];
        $scan = Diagnosis::create(['user_id' => $user->id, 'cycle_id' => $c->id, 'subject' => 'animal', 'species' => 'chicken', 'images' => ['x.jpg'], 'status' => 'queued']);
        $keys = array_keys(Medicine::forEnterprise('broilers'));
        $med = collect($keys)->first(fn ($k) => (Medicine::work($k, 'broilers')['days'] ?? 1) > 1);
        $answer = ['image_quality' => 'good', 'retake_advice' => '', 'observed' => ['Blood'], 'diagnosis' => 'Coccidiosis', 'cause_type' => 'parasite', 'confidence' => 80, 'severity' => 'moderate', 'urgency' => 'today', 'explanation' => 'x', 'alternatives' => [], 'actions_now' => ['Dry litter'], 'actions_today' => [], 'actions_week' => [], 'treatments' => [$t($med), $t('gypsum'), $t('other')], 'confirm_with' => 'Vet', 'contagious' => true, 'notifiable' => false, 'call_professional' => false, 'human_risk' => '', 'money_impact' => '', 'prevention' => [], 'questions' => [], 'rescan_days' => 3, 'progress' => ''];
        $this->assertNull(Medicine::dose('gypsum', 'broilers'));
        $safe = app(Doctor::class)->applySafety($answer, 'broilers');
        $this->assertCount(2, $safe['treatments'], 'A product for another crop is dropped.');
        $this->assertSame(Medicine::work($med, 'broilers')['rate'], $safe['treatments'][0]['dose']);
        $this->assertStringNotContainsString('900', $safe['treatments'][0]['name']);
        $scan->update(['status' => 'done', 'result' => $safe]);
        $this->get("/admin/doctor/{$scan->id}")->assertOk()->assertSee('Treatment, with the dose')->assertSee('Start this treatment');
        $this->post("/admin/doctor/{$scan->id}/treat", ['medicine' => $med, 'heads' => 100, 'kg' => 1])->assertSessionHasNoErrors();
        $this->assertSame(1, Treatment::where('diagnosis_id', $scan->id)->count());
        $this->assertSame(Medicine::work($med, 'broilers')['days'] - 1, Task::where('diagnosis_id', $scan->id)->count());
        $this->post("/admin/doctor/{$scan->id}/treat", ['medicine' => 'gypsum', 'heads' => 1])->assertSessionHasErrors();
        $this->assertSame('goats', Doctor::enterprise(new Diagnosis(['species' => 'Boer goat'])));
        $this->assertSame('tomatoes', Doctor::enterprise(new Diagnosis(['species' => 'tomato'])));
        $this->assertNull(Doctor::enterprise(new Diagnosis(['species' => 'rose bush'])));
    }

    public function test_insights_and_the_ai_report(): void
    {
        [$user, $farm] = $this->farm();
        $farm->update(['region' => 'Beitbridge', 'zone' => Place::zone('Beitbridge')]);
        $this->assertSame('V', $farm->zone);
        $c = $this->start($user, 'broilers', ['started_on' => today()->subDays(20)->toDateString()]);
        $this->start($user, 'maize');
        $this->post("/admin/cycles/{$c->id}/record", ['date' => today()->toDateString(), 'deaths' => 12, 'feed_kg' => 5, 'avg_weight_kg' => 0.4]);
        $page = $this->get('/admin/insights')->assertOk();
        foreach (['growth', 'losses', 'place'] as $theme) {
            $page->assertSee("theme={$theme}", false);
        }
        $fake = new class extends Claude
        {
            public string $sent = '';

            public function __construct() {}

            public function json(string $feature, string $system, array $content, array $schema): array
            {
                $this->sent = json_encode($content);

                return ['headline' => 'Your birds are behind', 'summary' => 'They weigh too little.', 'findings' => [['theme' => 'growth', 'level' => 'warning', 'title' => 'Light birds', 'explanation' => 'Half of target.', 'evidence' => '0.4 kg', 'action' => 'Check the feed.', 'money_effect' => '']], 'season' => 'Hot now.', 'place' => 'Dry area.', 'plan' => [['week' => 1, 'jobs' => ['Weigh 20 birds']]], 'missing' => []];
            }
        };
        $this->app->instance(Claude::class, $fake);
        $this->post('/admin/insights', ['theme' => 'all'])->assertSessionHasNoErrors()->assertRedirect();
        $r = Models\InsightReport::firstOrFail();
        $this->get("/admin/insights/{$r->id}")->assertOk()->assertSee('Your birds are behind')->assertSee('Weigh 20 birds');
        $this->assertStringNotContainsString($user->email, $fake->sent);
        $this->post("/admin/insights/{$r->id}/plan");
        $this->post("/admin/insights/{$r->id}/plan");
        $this->assertSame(1, Task::where('title', 'Weigh 20 birds')->count());
        [$bob] = $this->farm('bob@example.test');
        $this->actingAs($bob)->get("/admin/insights/{$r->id}")->assertNotFound();
    }

    public function test_the_builder_draws_prices_and_sends_a_request_that_we_answer(): void
    {
        [$user, $farm] = $this->farm();
        $this->get('/builder/fish?heads=3000')->assertRedirect('/builder');
        $this->actingAs($user)->get('/admin/builder')->assertOk()->assertSee('Fish');
        $this->get('/admin/builder/fish?heads=3000')->assertOk()->assertSee('<svg', false)->assertSee('Bill of materials');
        $this->get('/admin/builder/unicorns')->assertNotFound();
        $this->get('/admin/builder/fish?heads=3000')->assertOk()->assertSee('Let us build it for you');
        $this->assertStringContainsString('Total', $this->get('/admin/builder/fish?heads=3000&csv=1')->streamedContent());
        $this->post('/admin/builder/fish', ['heads' => 3000, 'do' => 'request'])->assertSessionHasErrors(['phone', 'place']);
        $this->post('/admin/builder/fish', ['heads' => 3000, 'do' => 'request', 'phone' => '0770000000', 'place' => 'Goromonzi'])->assertSessionHasNoErrors();
        $this->post('/admin/builder/fish', ['heads' => 3000, 'do' => 'place'])->assertSessionHasNoErrors();
        $this->use($farm);
        $this->assertSame('pond', Models\Plot::firstOrFail()->kind);
        $d = Design::firstOrFail();
        $this->assertSame('requested', $d->status);
        $this->post("/admin/designs/{$d->id}", ['do' => 'accept'])->assertStatus(422);
        [$boss] = $this->farm('boss@example.test');
        $boss->forceFill(['is_super' => true])->save();
        $this->actingAs($user)->get('/platform/builds')->assertNotFound();
        $this->actingAs($boss)->get('/platform/builds')->assertOk()->assertSee($d->name);
        $this->get("/admin/designs/{$d->id}")->assertNotFound();
        $this->get("/platform/builds/{$d->id}")->assertOk()->assertSee('0770000000');
        $this->post("/platform/builds/{$d->id}", ['status' => 'quoted'])->assertSessionHasErrors('quote');
        $this->post("/platform/builds/{$d->id}", ['status' => 'quoted', 'quote' => 7000, 'quote_note' => 'Three weeks'])->assertSessionHasNoErrors();
        $this->actingAs($user)->get("/admin/designs/{$d->id}")->assertOk()->assertSee('Three weeks');
        $this->post("/admin/designs/{$d->id}", ['do' => 'accept'])->assertSessionHasNoErrors();
        $this->assertSame('accepted', Design::withoutGlobalScope('farm')->first()->status);
    }

    public function test_empty_lists_suggest_what_to_add(): void
    {
        [$user, $farm] = $this->farm();
        $this->start($user, 'dairy');
        $this->use($farm);
        foreach (['items', 'recipes', 'budgets', 'reminders'] as $m) {
            $list = app(\App\Services\Suggest::class)->for($m);
            $this->assertNotEmpty($list, $m);
            $this->get("/admin/m/{$m}")->assertOk()->assertSee('We suggest these for your farm');
            foreach (array_keys($list) as $k) {
                $this->post("/admin/m/{$m}/suggested", ['key' => $k])->assertSessionHasNoErrors()->assertRedirect("/admin/m/{$m}");
            }
            $this->post("/admin/m/{$m}/suggested", ['key' => array_key_first($list)])->assertStatus(422);
        }
        $this->assertGreaterThan(3, Models\Recipe::first()->ingredients()->count());
    }

    public function test_the_phone_gets_the_same_guidance(): void
    {
        [$user] = $this->farm();
        $this->start($user, 'layers');
        $h = $this->token($user);
        $b = $this->getJson('/api/v1/bootstrap', $h)->assertOk()->json();
        $this->assertContains('health', $b['features']);
        $this->assertArrayHasKey('percent', $b['score']);
        $this->assertNotEmpty(collect($b['tasks'])->whereNotNull('mode'));
        $this->assertNotEmpty($this->getJson('/api/v1/health', $h)->assertOk()->json('items'));
        $this->getJson('/api/v1/insights', $h)->assertOk()->assertJsonStructure(['themes', 'insights', 'score', 'reports']);
        $this->getJson('/api/v1/builder', $h)->assertOk();
        $this->getJson('/api/v1/builder/fish?heads=500', $h)->assertOk()->assertJsonStructure(['drawings', 'bom', 'questions', 'grand']);
        $this->postJson('/api/v1/builder/fish', ['heads' => 500, 'do' => 'save'], $h)->assertCreated();
        $this->getJson('/api/v1/information', $h)->assertOk()->assertJsonStructure(['sources']);
    }
}
