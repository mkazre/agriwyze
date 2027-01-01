<?php

namespace Tests\Feature;

use App\Models\Charge;
use App\Models\Farm;
use App\Models\JournalLine;
use App\Models\LessonPass;
use App\Models\LessonSale;
use App\Models\Package;
use App\Models\PlatformSetting;
use App\Models\RevenueSchedule;
use App\Models\User;
use App\Services\Billing;
use App\Support\Hq;
use App\Support\Lessons;
use App\Support\Manual;
use App\Support\Menu;
use Tests\TestCase;

class LessonsTest extends TestCase
{
    private function right(string $key, int $mistakes = 0): array
    {
        return collect(Lessons::find($key)['quiz'])->map(fn ($q, $i) => $i < $mistakes ? ($q[2] + 1) % count($q[1]) : $q[2])->all();
    }

    private function hq(): array
    {
        return Hq::as(Hq::farm(), fn () => JournalLine::join('accounts', 'accounts.id', '=', 'journal_lines.account_id')->selectRaw('accounts.code, round(sum(debit - credit), 2) as n')->groupBy('accounts.code')->pluck('n', 'code')->map(fn ($v) => (float) $v)->all());
    }

    public function test_every_course_is_complete(): void
    {
        $all = Lessons::courses();
        $this->assertSame([Lessons::BASICS, ...array_keys(config('enterprises.types'))], array_keys($all));
        foreach ($all as $k => $c) {
            if ($k !== Lessons::BASICS) {
                $this->assertSame(array_map(fn ($t) => "$k.$t", array_keys(Lessons::THEMES)), array_keys($c['lessons']), $k);
            }
            $this->assertNotNull(Lessons::art("course-$k"), $k);
            foreach ($c['lessons'] as $key => $_) {
                $l = Lessons::find($key);
                $this->assertGreaterThanOrEqual(3, count($l['parts']), $key);
                $this->assertCount($k === Lessons::BASICS ? 5 : 4, $l['quiz'], $key);
                foreach ($l['quiz'] as [$q, $a, $ok, $why]) {
                    $this->assertCount(count($a), array_unique($a), "$key: $q");
                    $this->assertGreaterThanOrEqual(2, count($a), "$key: $q");
                    $this->assertArrayHasKey($ok, $a, "$key: $q");
                    $this->assertNotEmpty($why, "$key: $q");
                }
                $text = json_encode($l, JSON_UNESCAPED_UNICODE);
                // Doses belong in the treatment programme, where a vet can check them.
                $this->assertDoesNotMatchRegularExpression('~\d\s?(ml|mg|cc)\b|https?:|www\.|\x{2014}~iu', $text, $key);
                $k === Lessons::BASICS || $this->assertNotNull(Lessons::art($key), $key);
            }
        }
        $this->assertGreaterThanOrEqual(300, Lessons::count());
        // The right answer is not always in the same place.
        $at = collect(Lessons::find('maize.start')['quiz'])->merge(Lessons::find('goats.health')['quiz'])->merge(Lessons::find('fish.water')['quiz'])->pluck(2)->unique();
        $this->assertGreaterThan(1, $at->count());
    }

    public function test_general_lessons_and_the_first_of_each_course_are_free(): void
    {
        [$me] = $this->farm();
        $this->actingAs($me)->get('/admin/lessons')->assertOk()->assertSee('Goats')->assertSee('Open every course');
        $this->get('/admin/lessons?q=seedlings')->assertOk()->assertSee('Strong seedlings first');
        $this->get('/admin/lessons/course/goats')->assertOk()->assertSee('Read the eyelid')->assertSee('Buy this course');
        $this->get('/admin/lessons/goats.plan')->assertOk()->assertSee('What do you remember?');
        $this->get('/admin/lessons/goats.health')->assertOk()->assertSee('In this lesson')->assertDontSee('What do you remember?')->assertDontSee('Heartwater');
        $this->post('/admin/lessons/goats.health', ['a' => $this->right('goats.health')])->assertForbidden();
        $this->get('/admin/lessons/goats.nothing')->assertNotFound();
        $this->get('/admin/lessons/course/dragons')->assertNotFound();
        $this->post('/admin/lessons/buy/basics')->assertNotFound();
        $this->post('/admin/lessons/soil', ['a' => $this->right('soil', 2)])->assertRedirect();
        $this->assertNull(LessonPass::first()->passed_at);
        $this->get('/admin/lessons/soil')->assertSee('You may have one mistake');
        $this->post('/admin/lessons/soil', ['a' => [0]])->assertSessionHasErrors('a');
        $this->post('/admin/lessons/soil', ['a' => $this->right('soil', 1)])->assertRedirect();
        $code = LessonPass::first()->code;
        auth()->logout();
        $this->get("/c/$code")->assertOk()->assertSee('Owner')->assertSee('passed the lesson');
        $this->get('/c/NOPE')->assertNotFound();
    }

    public function test_one_course_is_paid_once_for_the_whole_farm_and_ends_with_a_certificate(): void
    {
        PlatformSetting::put('tax_rate', '15');
        [$me, $f] = $this->farm('a@example.test', 'home');
        $this->actingAs($me)->post('/admin/lessons/buy/goats')->assertRedirect();
        $this->post('/admin/lessons/buy/goats')->assertRedirect(); // twice gives the same bill
        $c = Charge::where('purpose', 'lessons')->sole();
        $this->assertSame([5.0, 0.75, 5.75, 'Course: Goats'], [$c->net, $c->tax, $c->amount, $c->description]);
        $this->get('/admin/lessons/goats.health')->assertSee('In this lesson');
        app(Billing::class)->settle($c, 'manual');
        $this->assertNull(LessonSale::sole()->ends_at);
        $this->assertSame([5.75, -5.0, -0.75], [$this->hq()['1010'], $this->hq()['4540'], $this->hq()['2100']]);
        $this->get('/admin/lessons/goats.health')->assertSee('Heartwater')->assertSee('how-goats.health.svg');
        $this->get('/admin/lessons/sheep.health')->assertSee('In this lesson');
        // A worker on the same farm may learn too. Somebody else may not.
        $w = User::create(['name' => 'Worker', 'email' => 'w@example.test', 'password' => 'password123']);
        $w->forceFill(['email_verified_at' => now()])->save();
        $f->users()->attach($w->id, ['role' => 'worker']);
        $this->actingAs($w)->get('/admin/lessons/goats.health')->assertSee('Heartwater');
        foreach (array_keys(Lessons::course('goats')['lessons']) as $k) {
            $this->post("/admin/lessons/$k", ['a' => $this->right($k)])->assertSessionHasNoErrors();
        }
        $pass = LessonPass::where(['user_id' => $w->id, 'lesson' => 'course:goats'])->sole();
        $this->get("/c/{$pass->code}")->assertOk()->assertSee('Worker')->assertSee('finished the course')->assertSee('8 lessons');
        [$other] = $this->farm('b@example.test');
        $this->actingAs($other)->get('/admin/lessons/goats.health')->assertSee('In this lesson');
    }

    public function test_all_courses_open_for_a_year_and_are_earned_day_by_day(): void
    {
        [$me, $f] = $this->farm();
        $this->actingAs($me)->post('/admin/lessons/buy/all')->assertRedirect();
        $c = Charge::where('purpose', 'lessons')->sole();
        app(Billing::class)->settle($c, 'manual');
        $this->assertSame(-35.0, $this->hq()['2300']);
        $this->get('/admin/lessons/fish.water')->assertSee('What do you remember?');
        $this->get('/admin/lessons')->assertSee('All courses are open for your farm until');
        $this->travel(73)->days();
        app(Billing::class)->recognise(today());
        $earned = RevenueSchedule::sole()->recognised;
        $this->assertEqualsWithDelta(7, $earned, .2);
        // A refund gives back what was not earned yet, and what was.
        $admin = User::create(['name' => 'Boss', 'email' => 'boss@example.test', 'password' => 'password123']);
        $admin->forceFill(['is_super' => true, 'email_verified_at' => now()])->save();
        $this->actingAs($admin)->get('/platform/lessons')->assertOk()->assertSee('All courses');
        $this->post('/platform/lessons/'.LessonSale::sole()->id.'/stop')->assertSessionHasErrors('reason');
        $this->post('/platform/lessons/'.LessonSale::sole()->id.'/stop', ['reason' => 'Asked for it'])->assertSessionHasNoErrors();
        $left = array_filter($this->hq(), fn ($v) => abs($v) > .004);
        $this->assertSame([], $left);
        $this->actingAs($me)->get('/admin/lessons/fish.water')->assertSee('In this lesson');
        // A gift, and then the year runs out.
        $this->actingAs($admin)->post('/platform/lessons/give', ['farm' => $f->id, 'note' => 'Prize'])->assertSessionHasNoErrors();
        $this->actingAs($me)->get('/admin/lessons/fish.water')->assertSee('What do you remember?');
        $this->travel(366)->days();
        $this->get('/admin/lessons/fish.water')->assertSee('In this lesson');
    }

    public function test_prices_and_the_package_switch(): void
    {
        [$me, $f] = $this->farm();
        $admin = User::create(['name' => 'Boss', 'email' => 'boss@example.test', 'password' => 'password123']);
        $admin->forceFill(['is_super' => true, 'email_verified_at' => now()])->save();
        $this->actingAs($admin)->post('/platform/lessons/prices', ['course_price' => 8, 'courses_price' => 50])->assertSessionHasNoErrors();
        $this->actingAs($me)->get('/admin/lessons/course/goats')->assertSee('$8.00')->assertSee('$50.00');
        $p = $f->subscription->package;
        $this->assertTrue($p->everything); // "every feature" alone does not give courses away
        $p->update(['features' => [...($p->features ?? []), 'courses']]);
        app(\App\Support\Access::class)->forget();
        $this->get('/admin/lessons/goats.health')->assertSee('Heartwater');
        $p->update(['features' => []]);
        app(\App\Support\Access::class)->forget();
        PlatformSetting::put('course_price', '0');
        $this->get('/admin/lessons/goats.health')->assertSee('Heartwater');
        // Learning goes on when the subscription has ended.
        PlatformSetting::put('course_price', '5');
        $f->subscription->update(['trial_ends_at' => now()->subDay(), 'free' => false]);
        app(\App\Support\Access::class)->forget();
        $this->post('/admin/lessons/goats.plan', ['a' => $this->right('goats.plan')])->assertSessionHasNoErrors();
        $this->post('/admin/lessons/buy/goats')->assertRedirect();
        $this->assertSame(1, Charge::where('purpose', 'lessons')->count());
    }

    public function test_the_guide_explains_every_tool_and_its_links_work(): void
    {
        [$me] = $this->farm();
        $me->farms()->first()->subscription->update(['free' => true]);
        $this->get('/how-to')->assertOk()->assertSee('Scan a receipt');
        $this->get('/how-to/receipts')->assertOk()->assertSee('Step by step')->assertSee('Try it on my farm');
        $this->actingAs($me)->get('/admin/guide')->assertOk();
        $this->get('/admin/guide?q=receipt')->assertOk()->assertSee('Scan a receipt');
        $this->get('/admin/guide?q=xyzzy')->assertOk()->assertSee('Nothing found');
        $this->get('/admin/guide/nothing')->assertNotFound();
        $links = collect(Menu::farm())->flatMap(fn ($s) => $s[1])->pluck(0);
        foreach (Manual::all() as $part => $x) {
            $this->assertNotNull(Lessons::art("guide-$part"), $part);
            foreach ($x['pages'] as $k => $p) {
                $this->assertGreaterThanOrEqual(2, count($p['steps']), $k);
                $this->get("/admin/guide/$k")->assertOk()->assertSee($p['name']);
                $this->assertContains($this->get($p['url'])->status(), [200, 302], "$k: {$p['url']}");
            }
        }
        // Every tool in the menu is explained somewhere.
        $said = collect(Manual::all())->flatMap(fn ($x) => collect($x['pages'])->pluck('url'));
        $text = mb_strtolower(file_get_contents(resource_path('manual/guide.txt')));
        foreach (collect(Menu::farm())->flatMap(fn ($s) => $s[1]) as $l) {
            $known = $said->contains(fn ($u) => str_starts_with($u, $l[0])) || str_contains($text, mb_strtolower($l[1]));
            $this->assertTrue($known || in_array($l[0], ['/admin/guide', '/admin/information'], true), "The guide says nothing about {$l[1]}");
        }
    }
}
