<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Farm;
use App\Models\Invoice;
use App\Models\Package;
use App\Models\Task;
use App\Models\User;
use App\Support\Access;
use DOMDocument;
use DOMXPath;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** The phone opens the website's own pages: the same words, forms, rules and farm, for everyone who signs in. */
class PhonePagesTest extends TestCase
{
    private User $u;

    private Farm $farm;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeTime(); // "3 seconds ago" must read the same on both
        $this->seed();
        $this->u = User::where('email', 'demo@farm.test')->firstOrFail();
        $this->farm = $this->u->farms()->first();
        $this->farm->update(['onboarded_at' => now()]);
        $this->farm->subscription->update(['package_id' => Package::where('slug', 'enterprise')->value('id')]);
    }

    private function phone(User $u, string $url, ?int $farm = null)
    {
        return $this->actingAs($u, 'sanctum')->getJson('/api/v1/page?'.http_build_query(['url' => $url]), $farm ? ['X-Farm-Id' => $farm] : []);
    }

    private function send(User $u, string $url, array $fields, array $more = [], ?int $farm = null)
    {
        return $this->actingAs($u, 'sanctum')->post('/api/v1/page', ['url' => $url, 'fields' => json_encode($fields)] + $more, ['Accept' => 'application/json'] + ($farm ? ['X-Farm-Id' => $farm] : []));
    }

    /** Every word, link, form and box in a tree of parts. */
    private function walk(array $parts, array &$out): void
    {
        foreach ($parts as $p) {
            if (is_string($p)) {
                $out['text'] .= $p;

                continue;
            }
            $out['text'] .= ' ';
            $e = $p['e'] ?? null;
            if (isset($p['u'])) {
                $out['links'][] = $p['u'];
            }
            if ($e === 'form') {
                $out['forms'][] = $p['m'].' '.$p['a'];
            }
            if (in_array($e, ['input', 'select'], true) && ($p['n'] ?? '') !== '') {
                $out['boxes'][] = $p['n'].'='.($p['v'] ?? '');
            }
            foreach (['h', 'c'] as $k) {
                $this->walk($p[$k] ?? [], $out);
            }
            $out['text'] .= ' ';
        }
    }

    private function seen(array $page): array
    {
        $out = ['text' => $page['title'].' ', 'links' => [], 'forms' => [], 'boxes' => []];
        $this->walk($page['actions'], $out);
        $this->walk($page['body'], $out);

        return $out;
    }

    private function words(string $t): string
    {
        return preg_replace('/\s+/u', '', $t);
    }

    /** Everything a browser shows on the page, read straight from its HTML. */
    private function site(string $html): array
    {
        $dom = new DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html);
        $x = new DOMXPath($dom);
        $not = "not(ancestor-or-self::*[@hidden or self::script or self::datalist or self::caption or self::option or self::textarea or name()='svg' or contains(concat(' ',@class,' '),' help ') or contains(concat(' ',@class,' '),' sr ') or contains(concat(' ',@class,' '),' tip ') or contains(concat(' ',@class,' '),' jump ') or contains(concat(' ',@class,' '),' bell ') or contains(concat(' ',@class,' '),' menu ') or contains(concat(' ',@class,' '),' pinning ')])";
        $get = fn ($q) => iterator_to_array($x->query("//main{$q}"));

        return [
            'texts' => array_filter(array_map(fn ($n) => $this->words($n->nodeValue), $get("//text()[$not]")), fn ($t) => $t !== ''),
            'forms' => array_map(fn ($f) => (strtolower($f->getAttribute('method')) ?: 'get').' '.$f->getAttribute('action'), $get("//form[$not]")),
            'boxes' => array_map(fn ($f) => $f->getAttribute('name'), $get("//*[(self::input or self::select or self::textarea) and @name and @name!='_token'][not(ancestor-or-self::*[contains(concat(' ',@class,' '),' pinning ')])]")),
        ];
    }

    /** Follows every link from the menu, and compares the browser with the phone on each page. */
    private function crawl(User $u, array $start, string $panel): int
    {
        $todo = $start;
        $done = [];
        while (($url = array_shift($todo)) !== null) {
            $key = preg_replace('/\d+/', '#', strtok($url, '?#'));
            // One page of each kind is enough.
            if (isset($done[$key]) || ! str_starts_with($url, $panel) || preg_match('~/(export|photo|prescription)~', $url)) {
                continue;
            }
            $done[$key] = true;
            $url = strtok($url, '#');
            Cache::flush(); // a crawl is faster than any person, so start the count of calls again
            $web = $this->actingAs($u, 'web')->get($url);
            $app = $this->phone($u, $url);
            if ($web->isRedirect()) {
                continue;
            }
            $this->assertSame($web->status(), $app->status() === 200 ? $app->json('status') : $app->status(), "$url has another answer on the phone");
            if ($web->status() !== 200) {
                continue;
            }
            $site = $this->site($web->getContent());
            $here = $this->seen($app->json());
            $all = $this->words($here['text']);
            foreach ($site['texts'] as $t) {
                $this->assertStringContainsString($t, $all, "$url: these words are missing on the phone");
            }
            $this->assertSame($site['forms'], $here['forms'], "$url: the forms differ");
            $names = array_map(fn ($b) => strtok($b, '='), $here['boxes']);
            sort($names);
            sort($site['boxes']);
            $this->assertSame($site['boxes'], $names, "$url: the boxes to fill in differ");
            $todo = array_merge($todo, $here['links']);
        }

        return count($done);
    }

    private function menu(User $u, string $panel = 'farm'): array
    {
        return collect($this->actingAs($u, 'sanctum')->getJson("/api/v1/menu?panel=$panel")->assertOk()->json('menu'))->flatMap(fn ($s) => $s['links'])->pluck('url')->all();
    }

    public function test_every_farm_page_is_the_same_on_the_phone(): void
    {
        $this->assertGreaterThan(80, $this->crawl($this->u, $this->menu($this->u), '/admin'));
    }

    public function test_every_page_of_our_own_panel_is_the_same_on_the_phone(): void
    {
        $this->u->forceFill(['is_super' => true])->save();
        $this->assertGreaterThan(15, $this->crawl($this->u, $this->menu($this->u, 'platform'), '/platform'));
    }

    public function test_each_role_gets_the_same_answers_as_in_the_browser(): void
    {
        $pages = $this->menu($this->u);
        foreach (['manager', 'accountant', 'vet', 'worker'] as $role) {
            $p = User::factory()->create();
            $this->farm->users()->attach($p, ['role' => $role]);
            $own = $this->menu($p);
            $this->assertLessThan(count($pages), count($own), $role);
            foreach ($pages as $url) {
                $web = $this->actingAs($p, 'web')->get($url)->status();
                $app = $this->phone($p, $url);
                $this->assertSame($web, $app->status() === 200 ? $app->json('status') : $app->status(), "$role on $url");
                if (in_array($url, $own, true)) {
                    $this->assertSame(200, $app->json('status'), "$role has $url in the menu but cannot open it");
                }
            }
            $this->phone($p, '/platform')->assertNotFound();
        }
    }

    public function test_a_form_saves_and_answers_with_the_next_page(): void
    {
        $r = $this->send($this->u, '/admin/m/tasks', [['title', 'Mend the gate'], ['due_on', today()->toDateString()], ['priority', 'normal']])->assertOk();
        $this->assertDatabaseHas('tasks', ['title' => 'Mend the gate', 'farm_id' => $this->farm->id]);
        $this->assertStringContainsString('/admin/m/tasks', $r->json('url'));
        $this->assertStringContainsString('Saved.', $this->seen($r->json())['text']);
        $list = fn () => $this->seen($this->phone($this->u, '/admin/m/tasks?q=Mend')->json())['text'];
        $this->assertStringContainsString('Mend the gate', $list());
        $this->assertStringNotContainsString('Saved.', $list());
        $id = Task::withoutGlobalScopes()->where('title', 'Mend the gate')->value('id');
        $this->send($this->u, "/admin/m/tasks/$id", [['_method', 'delete']])->assertOk();
        $this->assertDatabaseMissing('tasks', ['id' => $id]);
        $this->assertStringNotContainsString('Mend the gate', $list());
    }

    public function test_a_form_with_boxes_left_empty_saves(): void
    {
        $id = fn (string $code) => (string) \App\Models\Account::withoutGlobalScopes()->where(['farm_id' => $this->farm->id, 'code' => $code])->value('id');
        $r = $this->send($this->u, '/admin/finance/cash', [['direction', 'out'], ['amount', '25'], ['date', today()->toDateString()], ['account_id', $id('5000')], ['cash_id', $id('1000')], ['cycle_id', ''], ['memo', ' Layer mash ']], ['from' => '/admin/finance'])->assertOk();
        $this->assertStringContainsString('Posted.', $this->seen($r->json())['text']);
        $this->assertDatabaseHas('journal_entries', ['farm_id' => $this->farm->id, 'memo' => 'Layer mash']);
        $this->assertDatabaseMissing('journal_lines', ['cycle_id' => 0]);
    }

    public function test_a_wrong_form_comes_back_with_the_error_and_what_was_typed(): void
    {
        $r = $this->send($this->u, '/admin/finance/invoices/sale', [['number', 'KEEP-ME'], ['lines[0][description]', 'Twelve trays'], ['lines[0][quantity]', '12']], ['from' => '/admin/finance/invoices/sale/new'])->assertOk();
        $this->assertSame('/admin/finance/invoices/sale/new', $r->json('url'));
        $seen = $this->seen($r->json());
        $this->assertContains('number=KEEP-ME', $seen['boxes']);
        $this->assertContains('lines[0][description]=Twelve trays', $seen['boxes']);
        $this->assertContains('bad', $r->json('body.0.k'));
        $this->assertSame(0, Invoice::withoutGlobalScopes()->where('number', 'KEEP-ME')->count());
        // Nothing of it stays for the next page.
        $this->assertNotContains('number=KEEP-ME', $this->seen($this->phone($this->u, '/admin/finance/invoices/sale/new')->json())['boxes']);
    }

    public function test_pages_and_forms_belong_to_the_farm_that_is_open(): void
    {
        $this->actingAs($this->u, 'web')->post('/admin/farms', ['name' => 'Far away farm', 'package' => 'commercial'])->assertSessionHasNoErrors();
        $far = Farm::where('name', 'Far away farm')->firstOrFail();
        $far->update(['region' => 'Bulawayo', 'latitude' => -20.15, 'longitude' => 28.58, 'onboarded_at' => now()]);
        $this->farm->update(['region' => 'Mutare']);
        $this->send($this->u, '/admin/m/contacts', [['name', 'Only far'], ['kind', 'customer'], ['terms_days', '30']], [], $far->id)->assertOk();
        $this->assertSame($far->id, (int) Contact::withoutGlobalScopes()->where('name', 'Only far')->value('farm_id'));
        $this->assertStringNotContainsString('Only far', $this->seen($this->phone($this->u, '/admin/m/contacts', $this->farm->id)->json())['text']);
        $this->assertStringContainsString('Only far', $this->seen($this->phone($this->u, '/admin/m/contacts', $far->id)->json())['text']);
        $this->assertContains('name=Far away farm', $this->seen($this->phone($this->u, '/admin/settings', $far->id)->json())['boxes']);
        // Another person's farm stays closed.
        $this->phone(User::factory()->create(), '/admin', $far->id)->assertForbidden();
        $this->send(User::factory()->create(), '/admin/m/contacts', [['name', 'Thief'], ['kind', 'customer'], ['terms_days', '30']], [], $far->id)->assertForbidden();
        $this->assertDatabaseMissing('contacts', ['name' => 'Thief']);
    }

    public function test_only_our_own_pages_open(): void
    {
        foreach (['/', '/login', '/logout', '/api/v1/bootstrap', 'https://example.com/admin', '//example.com/admin', '/admin/../login', '/administrator', 'file:///etc/passwd'] as $bad) {
            $this->phone($this->u, $bad)->assertNotFound();
        }
        $this->phone($this->u, '/platform')->assertNotFound();
        $this->send($this->u, '/platform/settings/admin', [['email', 'demo@farm.test']])->assertNotFound();
        $this->actingAs($this->u, 'sanctum')->getJson('/api/v1/menu?panel=platform')->assertNotFound();
        app('auth')->forgetGuards();
        $this->getJson('/api/v1/page?url=/admin')->assertUnauthorized();
        $this->postJson('/api/v1/page', ['url' => '/admin/m/tasks'])->assertUnauthorized();
    }

    public function test_the_package_and_an_ended_subscription_count_on_these_pages_too(): void
    {
        $without = function (string $f) {
            $this->farm->subscription->update(['features' => [$f => false]]);
            app(Access::class)->forget();
        };
        $without('stock');
        $this->assertSame(403, $this->phone($this->u, '/admin/stock')->json('status'));
        $without('mobile');
        $this->assertSame(403, $this->phone($this->u, '/admin/stock')->json('status'));
        $this->actingAs($this->u, 'sanctum')->getJson('/api/v1/menu')->assertForbidden();
        $this->farm->subscription->update(['features' => [], 'free' => false, 'trial_ends_at' => now()->subYear(), 'paid_until' => now()->subYear()]);
        app(Access::class)->forget();
        $this->assertSame(200, $this->phone($this->u, '/admin/m/tasks')->json('status'));
        $r = $this->send($this->u, '/admin/m/tasks', [['title', 'Too late'], ['due_on', today()->toDateString()], ['priority', 'normal']]);
        $this->assertStringContainsString('/admin/billing', $r->json('url'));
        $this->assertDatabaseMissing('tasks', ['title' => 'Too late']);
    }

    public function test_photos_downloads_and_paper(): void
    {
        Storage::fake('local');
        $r = $this->send($this->u, '/admin/support', [['body', 'What is this spot?']], ['photo' => UploadedFile::fake()->image('leaf.jpg', 300, 300)])->assertOk();
        $this->assertStringContainsString('What is this spot?', $this->seen($r->json())['text']);
        $this->actingAs($this->u, 'sanctum')->get('/api/v1/page/file?url=/admin/m/tasks/export')->assertOk()->assertHeader('content-type', 'text/csv; charset=utf-8');
        $this->actingAs($this->u, 'sanctum')->getJson('/api/v1/page/file?url=/admin/m/tasks')->assertNotFound();
        $html = $this->actingAs($this->u, 'sanctum')->getJson('/api/v1/page/paper?url=/admin/finance/reports/profit-and-loss')->assertOk()->json('html');
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringContainsString('@media print', $html);
    }

    public function test_our_team_signs_in_without_a_farm(): void
    {
        $s = User::factory()->create(['password' => 'secret-pass-1']);
        $s->forceFill(['is_super' => true])->save();
        $r = $this->postJson('/api/v1/login', ['email' => $s->email, 'password' => 'secret-pass-1'])->assertOk()->assertJsonPath('user.staff', true)->assertJsonPath('farms', []);
        $h = ['Authorization' => 'Bearer '.$r->json('token')];
        app('auth')->forgetGuards();
        $this->getJson('/api/v1/me', $h)->assertOk()->assertJsonPath('user.staff', true);
        $this->getJson('/api/v1/page?url=/platform', $h)->assertOk()->assertJsonPath('status', 200);
        $this->getJson('/api/v1/page?url=/admin', $h)->assertForbidden();
        $this->postJson('/api/v1/logout', [], $h)->assertNoContent();
    }
}
