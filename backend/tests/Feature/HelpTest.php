<?php

namespace Tests\Feature;

use App\Models;
use App\Models\Ticket;
use App\Services\Claude;
use App\Support\Help;
use App\Support\Journey;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class HelpTest extends TestCase
{
    private function fake(array $says): object
    {
        $fake = new class($says) extends Claude
        {
            public array $turns = [];

            public string $system = '';

            public function __construct(public array $says) {}

            protected function ask(string $feature, string $system, array $content, ?array $format = null, ?array $turns = null): string
            {
                $this->turns = $turns ?? [];
                $this->system = $system;

                return json_encode($this->says ?: throw new RuntimeException('The AI service is busy. Please try again in a minute.'));
            }
        };
        $this->app->instance(Claude::class, $fake);

        return $fake;
    }

    public function test_every_instruction_in_the_platform_has_a_written_explanation(): void
    {
        $this->assertSame('ammonia', Help::find('High ammonia in House 1. Ammonia is 32 ppm. Open the curtains.'));
        $texts = [];
        foreach (config('enterprises.types') as $t) {
            foreach ($t['tasks'] as $x) {
                $x = array_values($x);
                $texts[] = implode('. ', array_filter($x, 'is_string'));
            }
        }
        foreach (config('feeding.guides') as $g) {
            array_push($texts, ...$g['never']);
        }
        for ($m = 1; $m <= 12; $m++) {
            foreach (\App\Services\Season::month($m, [])['jobs'] as $j) {
                $texts[] = $j['title'].'. '.$j['why'];
            }
        }
        foreach (config('health') as $lines) {
            foreach ($lines as $l) {
                $texts[] = $l[1].'. '.$l[5];
            }
        }
        $texts = array_unique($texts);
        $without = array_values(array_filter($texts, fn ($t) => ! Help::find($t)));
        $this->assertSame([], $without);
        foreach (array_keys(config('help')) as $k) {
            $t = Help::topic($k);
            $this->assertNotEmpty($t['how'], $k);
            $this->assertDoesNotMatchRegularExpression('~https?:|www\.|claude|anthropic~i', json_encode($t), $k);
        }
    }

    public function test_help_explains_then_the_ai_answers_and_remembers_the_talk(): void
    {
        [$user] = $this->farm();
        $fake = $this->fake(['answer' => 'Open the side away from the wind. See [this guide](https://example.com/x) or https://example.com/y', 'needs_person' => false]);
        $this->actingAs($user)->postJson('/admin/help', ['text' => 'High ammonia'])->assertOk()->assertJsonPath('topic.key', 'ammonia')->assertJsonPath('chat', true);
        $r = $this->postJson('/admin/help/ask', ['text' => 'High ammonia', 'question' => 'Which side?'])->assertOk()->assertJsonPath('ticket', false);
        $this->assertStringNotContainsString('http', $r['answer'], 'No outside links ever reach a farmer.');
        $this->postJson('/admin/help/ask', ['text' => 'High ammonia', 'question' => 'And at night?', 'thread' => $r['thread']])->assertOk();
        $this->assertCount(3, $fake->turns);
        $this->assertStringContainsString('High ammonia', $fake->turns[0]['content']);
    }

    public function test_when_the_ai_cannot_help_a_ticket_reaches_us_and_our_answer_reaches_them(): void
    {
        Mail::fake();
        Storage::fake();
        [$ann, $farm] = $this->farm('ann@example.test');
        [$ben] = $this->farm('ben@example.test');
        $this->fake(['answer' => 'I am not sure. Our team can answer.', 'needs_person' => true]);
        $r = $this->actingAs($ann)->postJson('/admin/help/ask', ['text' => 'High ammonia', 'question' => 'Is my fan broken?'])->assertJsonPath('ticket', true);
        $this->fake([]);
        $this->postJson('/admin/help/ask', ['text' => 'High ammonia', 'question' => 'x'])->assertStatus(503)->assertJsonPath('ticket', true);
        $this->post('/admin/support', ['body' => 'Is my fan broken?', 'about' => 'High ammonia', 'thread' => $r['thread'], 'photo' => UploadedFile::fake()->image('fan.jpg')])->assertSessionHasNoErrors();
        $t = Ticket::firstOrFail();
        $this->assertStringContainsString('I am not sure', $t->context, 'We see what was already said.');
        $m = $t->messages()->first();
        $this->get("/admin/support/{$t->id}")->assertOk();
        $this->get("/admin/support/{$t->id}/photo/{$m->id}")->assertOk();
        $this->actingAs($ben)->get("/admin/support/{$t->id}")->assertNotFound();
        $this->get("/admin/support/{$t->id}/photo/{$m->id}")->assertNotFound();
        $this->post("/platform/tickets/{$t->id}", ['body' => 'x'])->assertNotFound();
        $ben->forceFill(['is_super' => true])->save();
        $this->get('/platform/tickets')->assertOk()->assertSee('Is my fan broken?');
        $this->post("/platform/tickets/{$t->id}", ['body' => 'Check the belt first.'])->assertRedirect();
        Mail::assertQueued(\App\Mail\Notice::class, fn ($n) => $n->hasTo('ann@example.test'));
        $this->actingAs($ann)->get('/admin')->assertSee('answered your question');
        $this->get("/admin/support/{$t->id}")->assertSee('Check the belt first.');
        $this->assertFalse($t->fresh()->unread);
        $this->post("/admin/support/{$t->id}", ['body' => 'Thank you'])->assertSessionHasNoErrors();
        $this->assertSame('open', $t->fresh()->status);
    }

    public function test_the_product_never_names_the_ai_supplier_or_links_outside(): void
    {
        [$user] = $this->farm();
        $files = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views'), \FilesystemIterator::SKIP_DOTS)) as $f) {
            if (preg_match('~claude|anthropic|href="https?://~i', file_get_contents($f))) {
                $files[] = $f->getFilename();
            }
        }
        $this->assertSame([], $files);
        $this->actingAs($user)->get('/admin/feeding/dairy?heads=10')->assertOk()->assertDontSee('href="http', false)->assertDontSee('ILRI');
        // Sources are named in one place only.
        $this->get('/admin/information')->assertOk()->assertSee('ILRI')->assertDontSee('href="http', false);
        $this->get('/information')->assertOk()->assertSee('ILRI');
    }

    public function test_the_app_grows_with_the_farmer_one_tool_at_a_time(): void
    {
        [$user, $farm] = $this->farm('new@example.test');
        $this->use($farm);
        app(\App\Support\CurrentFarm::class)->remember($user, ['level' => 1]);
        $this->actingAs($user)->get('/admin')->assertOk()->assertDontSee('href="/admin/m/recipes"', false)->assertSee('more tools for later');
        $this->post('/admin/cycles', ['enterprise' => 'broilers', 'name' => 'B', 'quantity' => 50, 'started_on' => today()->subDays(9)->toDateString()]);
        $this->use($farm);
        $j = fn () => new Journey(app(\App\Support\CurrentFarm::class));
        $this->assertNull($j()->next($user->fresh()));
        foreach (range(0, 6) as $d) {
            Models\DailyRecord::create(['cycle_id' => Models\Cycle::first()->id, 'date' => today()->subDays($d), 'feed_kg' => 5]);
        }
        $next = $j()->next($user->fresh());
        $this->assertSame('/admin/m/treatments', $next['url']);
        $this->post('/admin/journey', ['do' => 'open', 'url' => $next['url']])->assertRedirect($next['url']);
        $this->get('/admin')->assertSee('href="/admin/m/treatments"', false);
        $this->use($farm);
        $this->assertNull($j()->next($user->fresh()), 'Never two new tools at once.');
        $this->travel(3)->days();
        $this->assertSame('/admin/stock', $j()->next($user->fresh())['url']);
        $this->post('/admin/journey', ['do' => 'later', 'url' => '/admin/stock']);
        $this->travel(3)->days();
        $this->use($farm);
        $this->assertNotSame('/admin/stock', $j()->next($user->fresh())['url'] ?? null);
        $this->post('/admin/journey', ['do' => 'open', 'url' => 'https://evil.test'])->assertRedirect();
        $this->assertStringNotContainsString('evil', (string) $this->post('/admin/journey', ['do' => 'open', 'url' => '//evil.test'])->headers->get('Location'));
    }

    public function test_the_tour_visits_every_tool_of_every_role(): void
    {
        [$owner, $farm] = $this->farm('o@example.test');
        foreach (array_keys(config('farm.roles')) as $role) {
            $u = $role === 'owner' ? $owner : Models\User::create(['name' => "R $role", 'email' => "$role@example.test", 'password' => 'password123']);
            $role === 'owner' || $farm->users()->attach($u->id, ['role' => $role]);
            $this->use($farm, $role);
            $stops = app(Journey::class)->tour($u->fresh());
            $this->assertGreaterThan(3, count($stops), $role);
            foreach ($stops as $s) {
                $this->actingAs($u->fresh())->get($s['url'].'?tour='.$s['key'])->assertOk()->assertSee('class="tour"', false);
            }
        }
    }

    public function test_phone_gets_plan_features_setup_and_tickets(): void
    {
        [$user, $farm] = $this->farm('p@example.test', 'home');
        $t = $user->createToken('t')->plainTextToken;
        $this->withToken($t)->getJson('/api/v1/bootstrap')->assertOk()->assertJsonPath('plan.state', 'trial')->assertJsonStructure(['features', 'setup', 'hint', 'answers', 'farm' => ['address', 'onboarded', 'owner']]);
        $this->getJson('/api/v1/help')->assertOk()->assertJsonStructure(['topics' => [['key', 'title', 'words']]]);
        $id = $this->postJson('/api/v1/support', ['body' => 'Hello'])->assertCreated()->json('id');
        $this->getJson("/api/v1/support/$id")->assertOk()->assertJsonPath('messages.0.body', 'Hello');
        $this->getJson('/api/v1/store')->assertOk();
        $this->getJson('/api/v1/enterprises')->assertOk();
        $this->postJson('/api/v1/cycles', ['enterprise' => 'layers', 'name' => 'Hens', 'quantity' => 10, 'started_on' => today()->toDateString()])->assertCreated();
        $this->postJson('/api/v1/journey', ['do' => 'tour-done'])->assertOk();
    }

    public function test_website_visitors_get_explanations_but_not_the_ai(): void
    {
        $this->postJson('/explain', ['text' => 'Keep litter dry. Wet litter brings ammonia.'])->assertOk()->assertJsonPath('topic.key', 'ammonia')->assertJsonMissingPath('chat');
        $this->get('/feeding/broilers')->assertOk()->assertSee('data-url="/explain"', false)->assertSee('data-help=', false);
        $this->postJson('/admin/help/ask', ['text' => 'x', 'question' => 'y'])->assertUnauthorized();
    }

    public function test_phone_onboarding_and_plans(): void
    {
        [$user, $farm] = $this->farm('q@example.test', 'home');
        $farm->update(['onboarded_at' => null]);
        $h = ['Authorization' => 'Bearer '.$user->createToken('t')->plainTextToken, 'X-Farm-Id' => $farm->id];
        $a = ['purpose' => 'home', 'experience' => 'new', 'region' => 'Mutare', 'enterprises' => ['broilers'], 'running' => ['broilers' => 50]];
        $this->postJson('/api/v1/welcome', $a, $h)->assertOk();
        $boot = $this->getJson('/api/v1/bootstrap', $h)->assertOk()->assertJsonPath('user.level', 1)->assertJsonPath('farm.onboarded', true)->assertJsonPath('toured', false)->json();
        $this->assertContains('/admin/store', $boot['shown']);
        $this->assertNotContains('/admin/devices', $boot['shown']);
        // Correcting the district later keeps the opened level and the list of what they farm.
        $this->use($farm);
        app(\App\Support\CurrentFarm::class)->remember($user, ['level' => 2]);
        $this->postJson('/api/v1/welcome', ['purpose' => 'home', 'experience' => 'new', 'region' => 'Nyanga'], $h)->assertOk();
        $this->assertSame(2, $user->fresh()->level);
        $this->assertSame(['broilers'], $farm->fresh()->enterprises);
        // A plan never hands out web addresses, and its reminders do not use up the package.
        $this->assertArrayNotHasKey('sources', $this->getJson('/api/v1/feeding/broilers?heads=50', $h)->assertOk()->json());
        $farm->subscription->update(['overrides' => ['limits' => ['m.reminders' => 0]]]);
        app(\App\Support\Access::class)->forget();
        $this->postJson('/api/v1/feeding/broilers', ['cycle' => $boot['cycles'][0]['id'], 'heads' => 50], $h)->assertSuccessful();
        $this->assertGreaterThan(0, \App\Models\Reminder::count());
        $this->getJson('/api/v1/bootstrap', ['X-Farm-Id' => 999999] + $h)->assertForbidden();
    }
}
