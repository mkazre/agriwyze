<?php

namespace Tests\Feature;

use App\Models\Community;
use App\Models\Farm;
use App\Models\Package;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Forum;
use App\Support\CurrentFarm;
use App\Support\Modules;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** One person, several farms, nothing shared between them. */
class FarmsTest extends TestCase
{
    private const MARK = 'QZXV';

    /** The demo farm with something in almost every list, all of it marked, and a new farm of the same owner. */
    private function two(): array
    {
        $this->seed();
        $u = User::where('email', 'demo@farm.test')->firstOrFail();
        $a = $u->farms()->first();
        $a->update(['name' => self::MARK.' farm', 'region' => 'Harare', 'street' => self::MARK.' road', 'latitude' => -17.3, 'longitude' => 31.3, 'onboarded_at' => now()]);
        foreach ($this->tables() as $t) {
            foreach (array_intersect(['name', 'title', 'tag', 'number', 'subject', 'details', 'notes', 'description', 'memo'], array_column(array_filter(Schema::getColumns($t), fn ($x) => ! str_contains($x['type_name'], 'int')), 'name')) as $c) {
                DB::table($t)->where('farm_id', $a->id)->whereNotNull($c)->orderBy('id')->each(fn ($r) => DB::table($t)->where('id', $r->id)->update([$c => self::MARK.$r->id.' '.substr((string) $r->$c, 0, 40)]));
            }
        }
        $this->actingAs($u)->post('/admin/farms', ['name' => 'Second farm', 'package' => 'commercial'])->assertSessionHasNoErrors()->assertRedirect('/admin');
        $b = Farm::where('name', 'Second farm')->firstOrFail();
        $b->subscription->update(['package_id' => Package::where('slug', 'enterprise')->value('id')]);

        return [$u, $a, $b];
    }

    private function tables(): array
    {
        return collect(Schema::getTableListing(schemaQualified: false))->filter(fn ($t) => Schema::hasColumns($t, ['id', 'farm_id']) && $t !== 'farm_user')->values()->all();
    }

    /** Everything held for a farm, as one text for each table. */
    private function all(Farm $f): array
    {
        $out = ['farm' => json_encode(DB::table('farms')->find($f->id)), 'member' => json_encode(DB::table('farm_user')->where('farm_id', $f->id)->get())];
        foreach ($this->tables() as $t) {
            $out[$t] = json_encode(DB::table($t)->where('farm_id', $f->id)->orderBy('id')->get());
        }

        // Opening the bell from a notification marks it as read, whichever farm is open.
        $out['bells'] = json_encode(DB::table('bells')->where('farm_id', $f->id)->orderBy('id')->get(['id', 'title', 'body']));

        return $out;
    }

    public function test_a_second_farm_shows_nothing_of_the_first_on_any_page(): void
    {
        [$u, $a, $b] = $this->two();
        $this->get('/admin')->assertRedirect('/admin/welcome');
        $this->get('/admin/welcome')->assertOk()->assertDontSee(self::MARK);
        $this->post('/admin/welcome', ['purpose' => 'both', 'experience' => 'experienced', 'region' => 'Mutare', 'enterprises' => ['layers'], 'running' => ['layers' => 20]])->assertSessionHasNoErrors();
        $this->get('/admin')->assertOk(); // things the system adds by itself are now in place
        $filled = collect($this->all($a))->filter(fn ($rows, $t) => ! in_array($t, ['farm', 'member'], true) && $rows !== '[]')->keys();
        $this->assertGreaterThan(20, $filled->count(), 'The first farm must have plenty to leak.');
        $before = $this->all($a);
        $seen = 0;
        $opened = [];
        $bad = [];
        foreach (Route::getRoutes() as $r) {
            $uri = $r->uri();
            if (! in_array('GET', $r->methods(), true) || ! preg_match('~^(admin|api/v1)(/|$)~', $uri) || str_contains($uri, 'choose') || $uri === 'admin/farms' || $uri === 'api/v1/farms' || $uri === 'admin/place/find' || $uri === 'api/v1/place/find') {
                continue;
            }
            $try = [$uri];
            if (str_contains($uri, '{key}') || str_contains($uri, '{key?}')) {
                $try = str_contains($uri, 'tools') ? ['admin/tools/break-even'] : array_map(fn ($k) => str_replace('{key}', $k, $uri), array_keys(Modules::all()));
            }
            foreach ($try as $path) {
                $path = preg_replace(['/\/\{(month|type|key)\?\}/', '/\{type\}/', '/\{direction\}/', '/\{name\}/', '/\{slug\}/', '/\{code\}/', '/\{n\}|\{message\}/'], ['', 'layers', 'sale', 'profit-and-loss', 'broilers', self::MARK, '0'], $path);
                $ids = [null];
                if (str_contains($path, '{id}')) {
                    $table = $this->tableFor($path);
                    $ids = $table ? DB::table($table)->where('farm_id', $a->id)->limit(3)->pluck('id')->all() : [1, 2];
                }
                foreach ($ids as $id) {
                    $url = '/'.str_replace('{id}', (string) $id, $path);
                    $x = $this->get($url, str_starts_with($path, 'api') ? ['X-Farm-Id' => $b->id, 'Accept' => 'application/json'] : []);
                    $seen++;
                    $body = str_replace(self::MARK.' farm', '', (string) ($x->baseResponse instanceof \Symfony\Component\HttpFoundation\StreamedResponse ? $x->streamedContent() : $x->getContent())); // the switcher names the other farm
                    $status = $x->baseResponse->getStatusCode();
                    if ($status === 200 && ! $id) {
                        $opened[] = [$url, str_starts_with($path, 'api')];
                    }
                    if ($status >= 500 || str_contains($body, self::MARK) || ($id && $this->tableFor($path) && $status === 200)) {
                        $bad[] = "$url $status".(str_contains($body, self::MARK) ? ' leaks '.substr($body, max(0, strpos($body, self::MARK) - 60), 120) : '');
                    }
                }
            }
        }
        $this->assertSame([], $bad);
        $this->assertGreaterThan(120, $seen);
        foreach ($this->all($a) as $t => $rows) {
            $this->assertSame($before[$t], $rows, "Looking at the second farm changed $t of the first.");
        }
        // The same pages do show the marks on the first farm, so the check above can see a leak.
        $this->assertGreaterThan(60, count($opened));
        $this->post("/admin/farms/{$a->id}/open");
        $shows = array_filter($opened, fn ($o) => str_contains(str_replace(self::MARK.' farm', '', (string) $this->get($o[0], $o[1] ? ['X-Farm-Id' => $a->id, 'Accept' => 'application/json'] : [])->baseResponse->getContent()), self::MARK));
        $this->assertGreaterThan(25, count($shows), implode(' ', array_column($shows, 0)));
    }

    private function tableFor(string $path): ?string
    {
        if (preg_match('~admin/m/([a-z-]+)/~', $path, $m)) {
            return (new (Modules::all()[$m[1]]['model']))->getTable();
        }
        foreach (['cycles/' => 'cycles', 'health/' => 'tasks', 'designs/' => 'designs', 'insights/' => 'insight_reports', 'doctor/' => 'diagnoses', 'scans/' => 'diagnoses', 'recipes/' => 'recipes', 'devices/' => 'devices', 'invoice/' => 'invoices', 'support/' => 'tickets'] as $part => $t) {
            if (str_contains($path, $part)) {
                return $t;
            }
        }

        return null;
    }

    public function test_work_on_one_farm_never_touches_the_other(): void
    {
        [$u, $a, $b] = $this->two();
        $b->update(['onboarded_at' => now()]);
        $before = $this->all($a);
        $this->post('/admin/place', ['region' => 'Mutare', 'latitude' => -18.97, 'longitude' => 32.67])->assertSessionHasNoErrors();
        $this->post('/admin/settings', ['name' => 'Second farm', 'hectares' => 3])->assertSessionHasNoErrors();
        $this->post('/admin/cycles', ['enterprise' => 'broilers', 'name' => 'B birds', 'quantity' => 50, 'started_on' => today()->toDateString()])->assertSessionHasNoErrors();
        $this->post('/admin/journey', ['do' => 'level', 'level' => 1]);
        $this->post('/admin/journey', ['do' => 'tour-done']);
        $this->post('/admin/m/contacts', ['name' => 'B buyer', 'type' => 'customer']);
        $this->get('/admin/health')->assertOk();
        // Records of the first farm cannot be changed from the second.
        foreach (['cycles' => '/admin/cycles/%d/record', 'tasks' => '/admin/tasks/%d/done', 'alerts' => '/admin/alerts/%d/resolve', 'reminders' => '/admin/reminders/%d/done', 'recipes' => '/admin/recipes/%d/produce'] as $t => $url) {
            foreach (DB::table($t)->where('farm_id', $a->id)->limit(2)->pluck('id') as $id) {
                $s = $this->post(sprintf($url, $id), ['date' => today()->toDateString(), 'quantity' => 1])->status();
                $this->assertContains($s, [302, 403, 404], sprintf($url, $id)); // that nothing changed is checked below
            }
        }
        foreach ($this->all($a) as $t => $rows) {
            $this->assertSame($before[$t], $rows, "$t of the first farm changed.");
        }

        // Each farm answers for itself: weather place, level and tour.
        $this->post("/admin/farms/{$a->id}/open")->assertRedirect('/admin');
        $this->get('/admin/farms')->assertOk()->assertSee('Second farm')->assertSee('Open now');
        $this->assertNotSame($a->fresh()->weather_key, $b->fresh()->weather_key);
        $h = fn ($f) => $this->getJson('/api/v1/bootstrap', ['X-Farm-Id' => $f->id])->assertOk()->json();
        [$x, $y] = [$h($a), $h($b)];
        $this->assertSame([3, 1], [$x['user']['level'], $y['user']['level']]);
        $this->assertSame([false, true], [$x['toured'], $y['toured']]);
        $this->assertSame(['B birds'], array_column($y['cycles'], 'name'));
        $this->assertCount(2, $y['farms']);
        $this->assertStringNotContainsString(self::MARK, str_replace(self::MARK.' farm', '', json_encode($y)));
    }

    public function test_a_form_stays_with_the_farm_its_page_was_opened_for(): void
    {
        [$u, $a] = $this->farm();
        $this->actingAs($u)->post('/admin/farms', ['name' => 'Other'])->assertSessionHasNoErrors();
        $b = Farm::where('name', 'Other')->first();
        $b->update(['onboarded_at' => now()]);
        // The second tab has the new farm open. The first tab still shows the old one, and saves there.
        $this->post('/admin/cycles', ['_farm' => $a->id, 'enterprise' => 'broilers', 'name' => 'Old tab', 'quantity' => 5, 'started_on' => today()->toDateString()])->assertSessionHasNoErrors();
        $this->assertSame([$a->id], DB::table('cycles')->pluck('farm_id')->all());
        [, $strange] = $this->farm('someone@example.test');
        $this->actingAs($u)->post('/admin/place', ['_farm' => $strange->id, 'region' => 'Mutare']);
        $this->assertNull($strange->fresh()->region, 'Never a farm of someone else.');
        $this->post("/admin/farms/{$strange->id}/open")->assertNotFound();
        $this->getJson('/api/v1/bootstrap', ['X-Farm-Id' => $strange->id])->assertForbidden();
    }

    public function test_adding_farms_has_a_switch_a_limit_and_its_own_trial(): void
    {
        [$u, $a] = $this->farm();
        $this->actingAs($u);
        $this->postJson('/api/v1/farms', ['name' => 'Two', 'package' => 'home'], ['X-Farm-Id' => $a->id])->assertCreated()->assertJsonCount(2, 'farms');
        $two = Farm::where('name', 'Two')->first();
        $this->assertSame(['home', 'trial'], [$two->subscription->package->slug, $two->subscription->state()]);
        $this->assertSame('enterprise', $a->fresh()->subscription->package->slug);
        $this->postJson('/api/v1/farms', ['name' => 'two'], ['X-Farm-Id' => $a->id])->assertJsonValidationErrors('name');
        $this->postJson('/api/v1/farms', ['name' => 'Three'], ['X-Farm-Id' => $a->id])->assertCreated();
        $this->postJson('/api/v1/farms', ['name' => 'Four'], ['X-Farm-Id' => $a->id])->assertJsonValidationErrors('name');
        $a->subscription->update(['period_end' => now()->addMonth()]);
        $this->postJson('/api/v1/farms', ['name' => 'Four'], ['X-Farm-Id' => $a->id])->assertCreated();
        $a->subscription->update(['features' => ['farms.add' => false], 'period_end' => now()->addMonth()]);
        $this->app->forgetScopedInstances();
        $this->assertContains($this->postJson('/api/v1/farms', ['name' => 'Five'], ['X-Farm-Id' => $a->id])->status(), [402, 403]);
    }

    public function test_each_limited_action_has_its_own_counter(): void
    {
        [$u, $a] = $this->farm();
        $this->actingAs($u);
        foreach (range(1, 25) as $i) {
            $this->getJson('/api/v1/farms', ['X-Farm-Id' => $a->id])->assertOk();
        }
        $this->getJson('/api/v1/place/find?q=Harare', ['X-Farm-Id' => $a->id])->assertOk();
        foreach (range(1, 19) as $i) {
            $this->getJson('/api/v1/place/find?q=Harare', ['X-Farm-Id' => $a->id])->assertOk();
        }
        $this->getJson('/api/v1/place/find?q=Harare', ['X-Farm-Id' => $a->id])->assertStatus(429);
        foreach (range(1, 11) as $i) {
            $last = $this->postJson('/api/v1/login', ['email' => 'x@example.test', 'password' => 'wrong']);
        }
        $last->assertStatus(429);
    }

    public function test_the_same_helper_on_two_farms_and_tickets_and_communities_by_farm(): void
    {
        [$u, $a] = $this->farm();
        $this->actingAs($u)->post('/admin/farms', ['name' => 'Other', 'package' => 'commercial']);
        $b = Farm::where('name', 'Other')->first();
        $b->update(['onboarded_at' => now()]);
        $this->post("/admin/farms/{$a->id}/open");
        $this->post('/admin/settings/users', ['name' => 'Tino', 'email' => 'tino@example.test', 'password' => 'password123', 'role' => 'manager'])->assertSessionHasNoErrors();
        $this->post("/admin/farms/{$b->id}/open");
        $this->post('/admin/settings/users', ['name' => 'Tino', 'email' => 'Tino@example.test', 'password' => 'otherpass99', 'role' => 'worker'])->assertSessionHasNoErrors();
        $t = User::where('email', 'tino@example.test')->first();
        $this->assertSame([$a->id => 'manager', $b->id => 'worker'], $t->farms()->pluck('farm_user.role', 'farms.id')->all());
        $this->assertTrue(password_verify('password123', $t->password), 'Their password is never changed by someone else.');
        [$s] = $this->farm('stranger@example.test');
        $this->actingAs($s)->post('/admin/settings/users', ['name' => 'T', 'email' => 'tino@example.test', 'password' => 'password123', 'role' => 'worker'])->assertSessionHasErrors('email');

        Ticket::create(['farm_id' => $a->id, 'user_id' => $u->id, 'subject' => 'Only here'])->forceFill(['unread' => true])->save();
        $n = fn ($f) => $this->actingAs($u)->getJson('/api/v1/bootstrap', ['X-Farm-Id' => $f->id])->json('answers');
        $this->assertSame([1, 0], [$n($a), $n($b)]);

        Community::ensureTopics();
        $c = Community::where('topic', 'broilers')->first();
        $at = app(CurrentFarm::class);
        $forum = app(Forum::class);
        $at->set($a);
        $forum->join($c, $u);
        $joined = fn ($f) => collect($this->getJson('/api/v1/communities', ['X-Farm-Id' => $f->id])->json('communities'))->where('joined', true)->count();
        $this->assertSame([1, 0], [$joined($a), $joined($b)]);
        app(CurrentFarm::class)->set($b);
        app(Forum::class)->join($c, $u);
        app(Forum::class)->leave($c, $u);
        $this->assertSame([1, 0], [$joined($a), $joined($b)], 'Leaving on one farm keeps it on the other.');
    }
}
