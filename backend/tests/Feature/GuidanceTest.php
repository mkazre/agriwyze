<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\Cycle;
use App\Models\Post;
use App\Models\Reminder;
use App\Models\Task;
use App\Services\FeedPlan;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class GuidanceTest extends TestCase
{
    public function test_a_hundred_dairy_cows_get_amounts_that_match_the_manual(): void
    {
        $p = app(FeedPlan::class)->make('dairy', ['heads' => 100, 'milk' => 15, 'season' => 'green']);
        $this->assertSame(100, array_sum(array_column($p['groups'], 'count')));
        $milking = $p['groups']['milking'];
        $this->assertSame(60, $milking['count']);
        $meal = collect($milking['feeds'])->firstWhere('feed', 'dairy_meal');
        $this->assertEquals(5, $meal['each'], 'Half a kilogram for each litre above five.');
        $this->assertEquals(300, $meal['daily']);
        $this->assertEquals(45 + 22.5, $milking['water_each'], '1 L per 10 kg weight plus 1.5 L per litre of milk.');
        $this->assertEquals(0, FeedPlan::dairyMeal(4));
        $this->assertEquals(8, FeedPlan::dairyMeal(40));
        $this->assertEqualsWithDelta(collect($p['buy'])->sum(fn ($b) => $b['kg'] * $b['price']), $p['cost'], 0.05);
    }

    public function test_every_guide_is_complete_and_never_hides_a_bad_figure(): void
    {
        foreach (config('feeding.guides') as $type => $g) {
            $this->assertNotNull(config("enterprises.types.{$type}"), $type);
            if (empty($g['phases'])) {
                $this->assertSame(100, array_sum(array_column($g['stages'], 'share')), "{$type} shares");
            }
            foreach (['green', 'dry'] as $season) {
                foreach ([1, 3, 100, 777] as $heads) {
                    $p = app(FeedPlan::class)->make($type, compact('heads', 'season'));
                    if (! $p['phases']) {
                        $this->assertSame($heads, array_sum(array_column($p['groups'], 'count')), $type);
                    }
                    foreach ($p['groups'] as $k => $group) {
                        $dry = collect($group['feeds'])->sum(fn ($f) => $f['each'] * match ($f['feed']) { 'green' => 0.2, 'milk' => 0.125, default => 0.9 });
                        $ratio = $dry / $g['stages'][$k]['weight'];
                        $max = match (true) { in_array($type, ['broilers', 'layers', 'roadrunners', 'turkeys'], true) => 0.12, $type === 'rabbits' => 0.1, default => 0.05 };
                        $this->assertTrue($ratio > 0.01 && $ratio <= $max, "{$type} {$k} {$season}: eats ".round($ratio * 100, 1).'% of body weight');
                    }
                }
            }
        }
        foreach (config('feeding.mixes') as $k => $mix) {
            $this->assertEqualsWithDelta(100, array_sum($mix['parts']), 0.01, $k);
        }
        $this->assertGreaterThan(15.5, FeedPlan::mix('dairy_meal')['protein']);
        $this->assertGreaterThan(20, FeedPlan::mix('beef_lick')['protein']);
        $this->assertEqualsWithDelta(12.5, FeedPlan::mix('fattening')['protein'], 1);
    }

    public function test_saving_a_plan_makes_reminders_and_keeps_the_farmers_own(): void
    {
        $this->travelTo('2026-08-10 09:00');
        [$user] = $this->farm();
        $herd = Cycle::create(['enterprise' => 'beef', 'name' => 'Main herd', 'started_on' => '2026-01-01', 'quantity' => 100, 'status' => 'active']);
        Reminder::create(['cycle_id' => $herd->id, 'title' => 'Count the herd', 'starts_on' => '2026-08-01']);
        $this->actingAs($user)->get("/admin/feeding/beef?cycle={$herd->id}")->assertOk()->assertSee('Breeding cows')->assertSee('Dry-season protein lick');
        for ($i = 0; $i < 2; $i++) {
            $this->post('/admin/feeding/beef', ['cycle' => $herd->id, 'heads' => 100, 'season' => 'dry'])->assertRedirect("/admin/cycles/{$herd->id}");
        }
        $this->assertSame(1, Reminder::where('source', 'own')->count());
        $this->assertSame(4, Reminder::where('source', 'feeding')->count(), 'Three feeding times and one to renew.');
        $daily = Reminder::where('source', 'feeding')->where('repeat', 'daily')->first();
        $this->assertSame('2026-10-31', $daily->ends_on->toDateString());
        $this->assertStringContainsString('27.5 kg a day', $daily->details);
        $this->get('/admin')->assertOk()->assertSee('Count the herd');

        $r = Reminder::where('source', 'own')->first();
        $this->post("/admin/reminders/{$r->id}/done");
        $this->post("/admin/reminders/{$r->id}/done");
        $this->assertSame(1, DB::table('reminder_ticks')->count());
        $this->assertTrue(Reminder::upcoming(1)->firstWhere('id', $r->id)['done']);

        [$other] = $this->farm('b@example.test');
        $this->actingAs($other)->post("/admin/reminders/{$r->id}/done")->assertNotFound();
        $this->post('/admin/feeding/beef', ['cycle' => $herd->id])->assertNotFound();
    }

    public function test_broiler_plan_follows_the_age_of_the_batch(): void
    {
        $this->farm();
        $batch = Cycle::create(['enterprise' => 'broilers', 'name' => 'B', 'started_on' => today()->subDays(20), 'quantity' => 200, 'status' => 'active']);
        $plan = app(FeedPlan::class)->make('broilers', ['heads' => 200]);
        $this->assertEqualsWithDelta(3.8, array_sum(array_column($plan['buy'], 'kg')) / 200, 0.3, 'Kilograms eaten by each bird in 42 days.');
        app(FeedPlan::class)->apply($batch, $plan, ['heads' => 200]);
        $this->assertSame(6, Reminder::count(), 'The starter phase is over, so two phases of three feeds remain.');
        $this->assertCount(3, Reminder::upcoming(1));
        $this->assertStringContainsString('Broiler grower', Reminder::upcoming(1)[0]['details']);
        $layers = Cycle::create(['enterprise' => 'layers', 'name' => 'L', 'started_on' => today()->subDays(60), 'quantity' => 50, 'status' => 'active']);
        $this->assertSame(['pullets' => 50], FeedPlan::forCycle($layers)['stage']);
    }

    public function test_reminders_repeat_on_the_right_days(): void
    {
        $this->farm();
        $r = new Reminder(['title' => 'x', 'active' => true, 'repeat' => 'monthly', 'starts_on' => '2026-01-31']);
        $due = fn ($d) => $r->dueOn(\Illuminate\Support\Carbon::parse($d));
        $this->assertTrue($due('2026-02-28'));
        $this->assertFalse($due('2026-03-30'));
        $r->repeat = 'weekly';
        $this->assertTrue($due('2026-02-07'));
        $this->assertFalse($due('2026-02-08'));
        $r->repeat = 'yearly';
        $this->assertTrue($due('2027-01-31'));
        $this->assertFalse($due('2025-01-31'));
        $r->ends_on = '2026-12-31';
        $this->assertFalse($due('2027-01-31'));
    }

    public function test_season_jobs_fit_the_farm_and_are_added_once(): void
    {
        $this->travelTo('2026-11-05 08:00');
        [$user] = $this->farm();
        $keys = array_merge(['all'], array_keys(config('enterprises.types')), array_column(config('enterprises.types'), 'group'));
        $this->assertSame(range(1, 12), array_keys(config('seasons')));
        foreach (config('seasons') as $n => $m) {
            foreach ($m['jobs'] as $j) {
                $this->assertSame([], array_diff(explode(',', $j[0]), $keys), "Month {$n}");
            }
        }
        Cycle::create(['enterprise' => 'maize', 'name' => 'M', 'started_on' => today(), 'hectares' => 1, 'status' => 'active']);
        $this->actingAs($user)->get('/admin/season')->assertOk()->assertSee('Plant with the first good rains')->assertDontSee('Inspect hives');
        $this->post('/admin/season/11');
        $n = Task::count();
        $this->post('/admin/season/11');
        $this->assertSame($n, Task::count());
        $this->assertGreaterThan(0, $n);
        foreach (['/admin/feeding', '/admin/feeding/dairy?heads=100', '/admin/feeding/fish?fish_g=50', '/admin/season', '/admin/season/6'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get('/admin/feeding/maize')->assertNotFound();
        $this->get('/admin/season/13')->assertNotFound();
    }

    public function test_community_posts_photos_and_comments_without_leaking_details(): void
    {
        Storage::fake();
        [$ann] = $this->farm('ann@example.test');
        $ann->forceFill(['name' => 'Ann Secretname'])->save();
        [$ben] = $this->farm('ben@example.test');
        $this->actingAs($ann)->get('/admin/community')->assertOk()->assertSee('Apples')->assertSee('Dairy cattle');
        $jpg = UploadedFile::fake()->image('tree.jpg', 2400, 1200);
        // Add a hidden comment block of the kind that carries GPS and device details.
        $raw = file_get_contents($jpg->getRealPath());
        file_put_contents($jpg->getRealPath(), substr($raw, 0, 2)."\xFF\xFE".pack('n', 14).'GPS-SECRET-1'.substr($raw, 2));
        $this->post('/admin/community/c/apples', ['kind' => 'question', 'body' => 'Why are my <b>leaves</b> yellow?', 'photos' => [$jpg]])->assertRedirect();
        $post = Post::firstOrFail();
        $saved = Storage::get($post->photos[0]);
        $this->assertStringNotContainsString('GPS-SECRET', $saved);
        $this->assertSame(1280, getimagesizefromstring($saved)[0]);

        $this->actingAs($ben)->get("/admin/community/post/{$post->id}")->assertOk()->assertSee('Ann')->assertDontSee('Secretname')->assertDontSee('ann@example.test')->assertDontSee('<b>leaves</b>', false);
        $this->post("/admin/community/post/{$post->id}/comment", ['body' => 'Check the iron.'])->assertSessionHasNoErrors();
        $this->post("/admin/community/post/{$post->id}/helpful");
        $api = ['Authorization' => 'Bearer '.$ben->createToken('t')->plainTextToken, 'Accept' => 'application/json'];
        $read = $this->getJson("/api/v1/posts/{$post->id}", $api)->assertOk()->json();
        $this->assertSame([1, 1, true], [$read['post']['helpful'], $read['post']['comments'], $read['post']['marked']]);
        $this->assertStringNotContainsString('example.test', json_encode($read));
        $this->get($read['post']['photos'][0])->assertOk();
        $this->get("/community/photo/{$post->id}/0")->assertForbidden();

        $uuid = (string) Str::uuid();
        foreach ([1, 2] as $_) {
            $this->postJson('/api/v1/communities/apples', ['kind' => 'tip', 'body' => 'Prune in June', 'uuid' => $uuid], $api)->assertCreated();
        }
        $this->assertSame(2, Post::count(), 'A retry from the phone does not post twice.');
    }

    public function test_reports_blocks_and_moderators_keep_people_safe(): void
    {
        [$mod] = $this->farm('mod@example.test');
        [$bad] = $this->farm('bad@example.test');
        $this->actingAs($mod)->post('/admin/community', ['name' => 'Apple growers of Nyanga', 'topic' => 'apples'])->assertRedirect('/admin/community/c/apple-growers-of-nyanga');
        $this->post('/admin/community', ['name' => 'Apple growers of Nyanga'])->assertSessionHasErrors('name');
        $this->actingAs($bad)->post('/admin/community/c/apple-growers-of-nyanga', ['kind' => 'tip', 'body' => 'Send me money'])->assertRedirect();
        $post = Post::firstOrFail();
        foreach (['hide', 'restore', 'ban'] as $action) {
            $this->post("/admin/community/post/{$post->id}/{$action}")->assertForbidden();
        }
        [$x] = $this->farm('x@example.test');
        $this->actingAs($x)->post("/admin/community/post/{$post->id}/delete")->assertForbidden();
        $this->post("/admin/community/post/{$post->id}/report", ['reason' => 'Spam']);
        $this->post("/admin/community/post/{$post->id}/report", ['reason' => 'Spam']);
        $this->assertNull($post->fresh()->hidden_at, 'One person reporting twice cannot hide a post.');
        foreach (['y', 'z'] as $n) {
            [$u] = $this->farm("{$n}@example.test");
            $this->actingAs($u)->post("/admin/community/post/{$post->id}/report", ['reason' => 'Spam']);
        }
        $this->assertNotNull($post->fresh()->hidden_at);
        $this->get("/admin/community/post/{$post->id}")->assertNotFound();
        $this->post("/admin/community/post/{$post->id}/comment", ['body' => 'x'])->assertNotFound();
        $this->actingAs($mod)->get('/admin/community/c/apple-growers-of-nyanga')->assertOk()->assertSee('Send me money');
        $this->post("/admin/community/post/{$post->id}/ban")->assertRedirect();
        $this->actingAs($bad)->post('/admin/community/c/apple-growers-of-nyanga/join', ['leave' => 1]);
        $this->post('/admin/community/c/apple-growers-of-nyanga', ['kind' => 'tip', 'body' => 'Back again'])->assertSessionHasErrors('body');

        $this->get('/admin/community');
        $this->post('/admin/community/c/apples', ['kind' => 'tip', 'body' => 'Buy my pills'])->assertRedirect();
        $this->actingAs($x)->get('/admin/community/c/apples')->assertSee('Buy my pills');
        $this->post("/admin/community/block/{$bad->id}");
        $this->get('/admin/community/c/apples')->assertDontSee('Buy my pills');
        $this->assertSame(0, Comment::count());
    }

    public function test_the_phone_gets_reminders_and_can_tick_them_offline(): void
    {
        [$user] = $this->farm();
        $r = Reminder::create(['title' => 'Milk', 'starts_on' => today(), 'time' => '05:00']);
        $api = ['Authorization' => 'Bearer '.$user->createToken('t')->plainTextToken, 'Accept' => 'application/json'];
        $this->assertCount(14, $this->getJson('/api/v1/bootstrap', $api)->assertOk()->json('reminders'));
        $this->postJson('/api/v1/sync', ['actions' => [['uuid' => (string) Str::uuid(), 'type' => 'reminder', 'data' => ['reminder_id' => $r->id, 'date' => today()->toDateString()]]]], $api)->assertJsonPath('results.0.ok', true);
        $this->assertTrue($this->getJson('/api/v1/bootstrap', $api)->json('reminders.0.done'));
        $this->getJson('/api/v1/feeding/dairy?heads=10', $api)->assertOk()->assertJsonPath('heads', 10);
        $this->getJson('/api/v1/communities', $api)->assertOk()->assertJsonStructure(['communities' => [['slug', 'joined']], 'feed']);
    }
}
