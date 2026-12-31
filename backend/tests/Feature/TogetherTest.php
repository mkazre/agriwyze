<?php

namespace Tests\Feature;

use App\Models\Bell;
use App\Models\Booking;
use App\Models\Circle;
use App\Models\CircleEntry;
use App\Models\Cycle;
use App\Models\DailyRecord;
use App\Models\Diagnosis;
use App\Models\Expert;
use App\Models\FarmReport;
use App\Models\LessonPass;
use App\Models\NearbyWarning;
use App\Models\Pool;
use App\Models\Task;
use App\Models\Treatment;
use App\Models\User;
use App\Services\CircleBook;
use App\Services\Ledger;
use App\Services\Nearby;
use Tests\TestCase;

class TogetherTest extends TestCase
{
    private function near(string $email, float $lat = -17.8, float $lon = 31.0): array
    {
        [$u, $f] = $this->farm($email);
        $f->update(['latitude' => $lat, 'longitude' => $lon]);

        return [$u, $f];
    }

    public function test_farms_buy_together_and_share_a_trip(): void
    {
        [$a, $fa] = $this->near('a@example.test');
        [$b, $fb] = $this->near('b@example.test');
        [$c] = $this->near('c@example.test');
        $form = ['title' => 'Layer mash', 'unit' => 'bag', 'goal' => 20, 'own' => 8, 'price' => 24, 'alone' => 28, 'place' => 'Bindura', 'closes_on' => today()->addDays(5)->toDateString(), 'on_day' => today()->addDays(6)->toDateString(), 'phone' => '0772 111 222', 'pay' => 'EcoCash 0772'];
        $this->actingAs($a)->post('/admin/group-buying', $form)->assertSessionHasNoErrors()->assertRedirect();
        $p = Pool::first();
        $this->actingAs($b)->get('/admin/group-buying')->assertOk()->assertSee('Layer mash');
        $this->get($p->path())->assertOk()->assertDontSee('0772 111 222')->assertDontSee('EcoCash');
        $this->post($p->path().'/note', ['body' => 'x'])->assertNotFound();
        $this->post($p->path().'/join', ['quantity' => 12, 'phone' => '0773 333 444'])->assertSessionHasNoErrors();
        $this->get($p->path())->assertSee('0772 111 222')->assertSee('$288.00');
        $this->assertTrue(Bell::where('user_id', $a->id)->where('title', 'like', 'Enough farms joined%')->exists());
        $this->actingAs($c)->get($p->path())->assertDontSee('0773 333 444');
        $this->post($p->path().'/set')->assertNotFound();
        $this->actingAs($a)->post($p->path().'/set')->assertSessionHasNoErrors();
        $this->actingAs($c)->get($p->path())->assertNotFound();
        $this->actingAs($b)->post($p->path().'/leave')->assertSessionHasErrors('pool');

        $this->actingAs($a)->post('/admin/trips', ['title' => 'To Mbare', 'unit' => 'crate', 'goal' => 40, 'own' => 10, 'cost' => 60, 'place' => 'Bindura', 'to_place' => 'Mbare', 'closes_on' => today()->toDateString(), 'on_day' => today()->addDay()->toDateString(), 'phone' => '0772 111 222'])->assertSessionHasNoErrors();
        $t = Pool::where('kind', 'trip')->first();
        $this->actingAs($b)->post($t->path().'/join', ['quantity' => 31, 'phone' => '0773 333 444'])->assertSessionHasErrors('pool');
        $this->post($t->path().'/join', ['quantity' => 20, 'phone' => '0773 333 444'])->assertSessionHasNoErrors();
        $this->assertSame([40.0, 20.0], [$t->fresh('joins')->pays(20), $t->fresh('joins')->pays(10)]);
        $worker = User::create(['name' => 'W', 'email' => 'w@example.test', 'password' => 'password123']);
        $fb->users()->attach($worker, ['role' => 'worker']);
        $this->actingAs($worker)->post($t->path().'/leave')->assertForbidden();
    }

    private function scan($farm, string $what = 'Newcastle disease (likely)', array $change = []): void
    {
        $this->use($farm);
        $c = Cycle::firstOrCreate(['enterprise' => 'broilers', 'name' => 'B'], ['status' => 'active', 'started_on' => today()->subDays(9), 'quantity' => 50]);
        Diagnosis::create(['subject' => 'animal', 'species' => 'chicken', 'cycle_id' => $c->id, 'images' => [], 'status' => 'done', 'result' => $change + ['diagnosis' => $what, 'contagious' => true, 'confidence' => 80, 'cause_type' => 'infection', 'image_quality' => 'good']]);
    }

    public function test_a_disease_warning_needs_three_other_farms_and_respects_the_opt_out(): void
    {
        [$me, $mine] = $this->near('me@example.test');
        $this->use($mine);
        Cycle::create(['enterprise' => 'layers', 'name' => 'Hens', 'status' => 'active', 'started_on' => today(), 'quantity' => 10]);
        $farms = [];
        foreach (['a', 'b', 'c'] as $i => $n) {
            [$u, $f] = $this->near("$n@example.test", -17.8 + ($i + 1) * .05);
            $farms[] = $f;
            $this->scan($f);
        }
        $farms[2]->update(['share_signs' => false]);
        app(Nearby::class)->run();
        $this->assertSame(0, NearbyWarning::withoutGlobalScopes()->count());
        $farms[2]->update(['share_signs' => true]);
        $this->assertGreaterThan(0, app(Nearby::class)->run());
        $w = NearbyWarning::withoutGlobalScopes()->get();
        $this->assertSame([$mine->id], $w->pluck('farm_id')->all(), 'Each of the three has only two others near.');
        $this->assertSame(['Newcastle disease', true, 10], [$w[0]->what, $w[0]->mine, $w[0]->km]);
        $this->assertSame(0, app(Nearby::class)->run(), 'Told once.');
        $this->actingAs($me)->get('/admin/nearby')->assertOk()->assertSee('Newcastle disease')->assertDontSee('Farm of a@example.test');
        $this->post('/admin/nearby', [])->assertRedirect();
        $this->assertFalse($mine->fresh()->share_signs);
        $this->get('/admin/settings')->assertOk()->assertSee('share_signs');
    }

    public function test_an_expert_sees_records_only_while_the_booking_is_open(): void
    {
        [$me, $farm] = $this->near('me@example.test');
        $vet = User::create(['name' => 'Dr Moyo', 'email' => 'vet@example.test', 'password' => 'password123']);
        $vet->forceFill(['email_verified_at' => now()])->save();
        $boss = User::create(['name' => 'Boss', 'email' => 'boss@example.test', 'password' => 'password123']);
        $boss->forceFill(['is_super' => true, 'email_verified_at' => now()])->save();
        $page = ['kind' => 'vet', 'name' => 'Dr Moyo', 'about' => 'Poultry', 'phone' => '0712 000 111', 'place' => 'Harare', 'km' => 100, 'visit_price' => 25];
        $this->actingAs($vet)->post('/buyer/expert', $page)->assertSessionHasErrors('licence');
        $this->post('/buyer/expert', $page + ['licence' => 'V-12'])->assertSessionHasNoErrors();
        $e = Expert::first();
        $this->actingAs($me)->get("/admin/experts/{$e->id}")->assertNotFound();
        $this->actingAs($boss)->get('/platform/together')->assertOk()->assertSee('V-12');
        $this->post("/platform/together/yes/{$e->id}")->assertRedirect();
        $this->use($farm);
        $c = Cycle::create(['enterprise' => 'layers', 'name' => 'Hens A', 'status' => 'active', 'started_on' => today()->subDays(150), 'quantity' => 90]);
        Treatment::create(['cycle_id' => $c->id, 'date' => today(), 'kind' => 'vaccine', 'product' => 'Vaccine X']);
        $this->actingAs($me)->get('/admin/experts')->assertOk()->assertSee('Dr Moyo')->assertDontSee('0712 000 111');
        $this->post("/admin/experts/{$e->id}", ['way' => 'call', 'about' => 'x', 'day' => today()->addDay()->toDateString(), 'time' => '09:00', 'phone' => '0772 999 888'])->assertSessionHasErrors('way');
        $this->post("/admin/experts/{$e->id}", ['way' => 'visit', 'about' => 'Hens cough', 'day' => today()->addDay()->toDateString(), 'time' => '09:00', 'phone' => '0772 999 888', 'share' => 1])->assertSessionHasNoErrors();
        $b = Booking::withoutGlobalScopes()->first();
        $this->actingAs($vet)->get("/buyer/expert/{$b->id}")->assertOk()->assertSee('Hens cough')->assertDontSee('Vaccine X')->assertDontSee('0772 999 888');
        $this->post("/buyer/expert/{$b->id}/agree", ['day' => today()->addDays(2)->toDateString(), 'time' => '10:00'])->assertSessionHasNoErrors();
        $this->get("/buyer/expert/{$b->id}")->assertSee('Vaccine X')->assertSee('0772 999 888')->assertSee('Hens A');
        $this->post("/buyer/expert/{$b->id}/done", ['report' => 'Air the house.', 'again_on' => today()->addDays(9)->toDateString()])->assertSessionHasNoErrors();
        $this->get("/buyer/expert/{$b->id}")->assertDontSee('Vaccine X');
        $this->actingAs($me)->get("/admin/bookings/{$b->id}")->assertSee('Air the house.');
        $this->use($farm);
        $this->assertSame(1, Task::where('title', 'Follow-up with Dr Moyo')->count());
        $this->post("/admin/bookings/{$b->id}/stars", ['stars' => 5, 'review' => 'Kind'])->assertSessionHasNoErrors();
        $this->assertSame([5.0, 1], $e->score());
        [$x] = $this->near('x@example.test');
        $this->actingAs($x)->get("/admin/bookings/{$b->id}")->assertNotFound();
        $this->get("/buyer/expert/{$b->id}")->assertNotFound();
    }

    public function test_a_loan_report_can_be_checked_and_stopped(): void
    {
        [$me, $farm] = $this->near('me@example.test');
        $this->use($farm);
        $c = Cycle::create(['enterprise' => 'layers', 'name' => 'Hens A', 'status' => 'active', 'started_on' => today()->subDays(150), 'quantity' => 90]);
        DailyRecord::create(['cycle_id' => $c->id, 'date' => today(), 'deaths' => 2]);
        $l = app(Ledger::class);
        $l->cash('in', today()->toDateString(), $l->account('4100')->id, $l->account('1000')->id, 500, 'Eggs');
        $l->cash('out', today()->toDateString(), $l->account('5000')->id, $l->account('1000')->id, 300, 'Feed');
        $this->actingAs($me)->post('/admin/farm-report', ['kind' => 'loan', 'for' => 'stock', 'amount' => 1200, 'months' => 12, 'rate' => 0])->assertSessionHasNoErrors();
        $this->use($farm);
        $r = FarmReport::first();
        $this->assertEquals([100, 200, 50], [$r->data['loan']['each'], $r->data['loan']['left'], $r->data['loan']['bad']]);
        $this->get("/admin/farm-report/{$r->id}")->assertOk()->assertSee('would not cover it');
        $this->post('/admin/farm-report', ['kind' => 'insurance'])->assertSessionHasNoErrors();
        auth()->logout();
        $this->get("/r/{$r->code}")->assertOk()->assertSee('nothing was changed')->assertSee('Hens A');
        $d = $r->data;
        $d['money']['income'] = 9000;
        FarmReport::withoutGlobalScopes()->whereKey($r->id)->update(['data' => json_encode($d)]);
        $this->get("/r/{$r->code}")->assertSee('Do not trust this report');
        $this->actingAs($me)->post("/admin/farm-report/{$r->id}/stop")->assertRedirect();
        $this->get("/r/{$r->code}")->assertNotFound();
    }

    public function test_the_book_of_a_savings_group_adds_up(): void
    {
        [$me] = $this->near('me@example.test');
        [$two] = $this->near('two@example.test');
        [$out] = $this->near('out@example.test');
        $this->actingAs($me)->post('/admin/groups', ['kind' => 'savings', 'name' => 'Kubatana', 'every' => 'month', 'rate' => 5, 'share' => 20])->assertSessionHasNoErrors();
        $c = Circle::first();
        $u = "/admin/groups/{$c->id}";
        $this->post("$u/people", ['name' => 'Tendai'])->assertSessionHasNoErrors();
        $this->actingAs($two)->get($u)->assertNotFound();
        $this->post('/admin/groups/join', ['code' => strtolower($c->code)])->assertSessionHasNoErrors();
        $this->get($u)->assertForbidden();
        [$chair, $tendai, $asked] = $c->people()->orderBy('id')->get()->all();
        $this->actingAs($me)->post("$u/people/{$asked->id}", ['do' => 'in', 'as' => $tendai->id])->assertSessionHasNoErrors();
        $this->assertSame($two->id, $tendai->fresh()->user_id);
        $put = fn (string $kind, float $n, $p = null, array $more = []) => $this->post("$u/entries", $more + ['kind' => $kind, 'amount' => $n, 'person_id' => $p?->id, 'on_day' => today()->toDateString()]);
        $put('saving', 100, $chair)->assertSessionHasNoErrors();
        $put('saving', 300, $tendai)->assertSessionHasNoErrors();
        $put('loan', 500, $tendai, ['months' => 2])->assertSessionHasErrors('amount');
        $put('loan', 200, $tendai, ['months' => 2])->assertSessionHasNoErrors();
        $s = app(CircleBook::class)->sums($c->fresh('people'));
        $this->assertSame([200.0, 400.0, 220.0, 20.0], [$s['box'], $s['saved'], $s['out'], $s['earned']]);
        $this->assertSame([105.0, 315.0], [$s['people'][$chair->id]->share, $s['people'][$tendai->id]->share]);
        $put('repay', 221, $tendai)->assertSessionHasErrors('amount');
        $put('repay', 220, $tendai)->assertSessionHasNoErrors();
        $put('payout', 105, $chair)->assertSessionHasNoErrors();
        $s = app(CircleBook::class)->sums($c->fresh('people'));
        $this->assertSame([315.0, 0.0, 315.0, 20.0], [$s['box'], $s['people'][$chair->id]->share, $s['people'][$tendai->id]->share, $s['earned']]);
        $loan = CircleEntry::where('kind', 'loan')->first();
        $this->post("$u/entries/{$loan->id}", ['why' => 'x'])->assertSessionHasErrors('amount');
        $this->assertNull($loan->fresh()->void_at);
        $this->actingAs($two)->get($u)->assertOk()->assertSee('Kubatana')->assertDontSee('Write in the book');
        $this->post("$u/entries", ['kind' => 'saving'])->assertForbidden();
        $this->actingAs($me)->post("$u/people/{$chair->id}", ['do' => 'role', 'role' => 'member'])->assertSessionHasErrors('role');
        $this->assertSame('chair', $chair->fresh()->role);
        $this->post("$u/meetings", ['day' => today()->addDay()->toDateString(), 'time' => '14:00'])->assertSessionHasNoErrors();
        $this->assertTrue(Bell::where('user_id', $two->id)->where('title', 'Meeting of Kubatana')->exists());
        $this->actingAs($out)->get($u)->assertNotFound();
    }

    public function test_lessons_are_sound_and_give_a_certificate(): void
    {
        [$me] = $this->farm();
        $this->actingAs($me)->get('/admin/lessons')->assertOk();
        foreach (config('lessons') as $k => $l) {
            $this->assertCount(5, $l['quiz'], $k);
            foreach ($l['quiz'] as $q) {
                $this->assertArrayHasKey($q[2], $q[1], "$k: {$q[0]}");
            }
            $this->get("/admin/lessons/$k")->assertOk();
        }
        $right = array_column(config('lessons.soil.quiz'), 2);
        $this->post('/admin/lessons/soil', ['a' => array_fill(0, 5, 5)])->assertRedirect();
        $this->assertNull(LessonPass::first()->passed_at);
        $this->get('/admin/lessons/soil')->assertSee('You need 80%');
        $this->post('/admin/lessons/soil', ['a' => $right])->assertRedirect();
        $code = LessonPass::first()->code;
        auth()->logout();
        $this->get("/c/$code")->assertOk()->assertSee('Owner')->assertSee('Soil');
        $this->get('/c/NOPE')->assertNotFound();
    }
}
