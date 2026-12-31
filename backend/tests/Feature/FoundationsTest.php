<?php

namespace Tests\Feature;

use App\Jobs\SendPush;
use App\Mail\Notice;
use App\Models\Alert;
use App\Models\Bell;
use App\Models\Community;
use App\Models\PlatformSetting;
use App\Models\Post;
use App\Models\PushDevice;
use App\Models\Reminder;
use App\Models\Task;
use App\Models\User;
use App\Services\Notify;
use App\Services\Push;
use App\Support\Shelf;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FoundationsTest extends TestCase
{
    /** A picture with as much detail as a real photo. */
    private function busy(int $w, int $h): UploadedFile
    {
        $img = imagecreatetruecolor($w, $h);
        mt_srand(4);
        for ($i = 0; $i < 9000; $i++) {
            imagefilledellipse($img, mt_rand(0, $w), mt_rand(0, $h), mt_rand(4, 140), mt_rand(4, 140), mt_rand(0, 0xFFFFFF));
        }
        imagejpeg($img, $f = tempnam(sys_get_temp_dir(), 'awt'), 92);

        return new UploadedFile($f, 'big.jpg', 'image/jpeg', null, true);
    }

    private function bunny(): void
    {
        PlatformSetting::put('bunny_zone', 'agri');
        PlatformSetting::put('bunny_region', 'jh');
        PlatformSetting::putSecret('bunny_key', 'zone-pass');
    }

    public function test_a_big_photo_becomes_small_and_counts_what_is_really_kept(): void
    {
        Storage::fake();
        [, $farm] = $this->farm();
        $this->use($farm);
        $file = $this->busy(3000, 2250);
        $this->assertGreaterThan(1_000_000, $file->getSize());
        $path = Shelf::photo($file, 'community');
        $this->assertStringEndsWith('.webp', $path);
        [$w] = getimagesizefromstring(Storage::get($path));
        $this->assertSame(1280, $w);
        $this->assertLessThan(260_000, Storage::size($path));
        $this->assertLessThan(45_000, Storage::size(Shelf::small($path)));
        $this->assertSame(Storage::size($path) + Storage::size(Shelf::small($path)), (int) $farm->fresh()->storage_bytes);
        Shelf::delete([$path]);
        $this->assertSame(0, (int) $farm->fresh()->storage_bytes);
        $this->assertSame([], Storage::allFiles());
    }

    public function test_photos_move_to_bunny_and_are_still_shown_after_the_copy_here_is_gone(): void
    {
        Storage::fake();
        [$u, $farm] = $this->farm();
        $this->use($farm);
        $this->bunny();
        $far = [];
        Http::fake(function ($r) use (&$far) {
            $this->assertSame('zone-pass', $r->header('AccessKey')[0]);
            $this->assertStringStartsWith('https://jh.storage.bunnycdn.com/agri/', $r->url());
            if ($r->method() === 'PUT') {
                $this->assertSame(strtoupper(hash('sha256', $r->body())), $r->header('Checksum')[0]);
                $far[$r->url()] = $r->body();

                return Http::response('', 201);
            }
            if ($r->method() === 'DELETE') {
                unset($far[$r->url()]);

                return Http::response('', 200);
            }

            return isset($far[$r->url()]) ? Http::response($far[$r->url()]) : Http::response('', 404);
        });
        $path = Shelf::photo($this->busy(900, 700), 'community');
        $this->assertSame([2, 0], Shelf::move());
        $this->assertTrue(Storage::exists($path)); // the nightly backup takes it first
        $this->travel(3)->days();
        $this->assertSame([0, 2], Shelf::move());
        $this->assertFalse(Storage::exists($path));
        Community::ensureTopics();
        $post = Post::create(['community_id' => Community::first()->id, 'user_id' => $u->id, 'kind' => 'photo', 'body' => 'x', 'photos' => [$path]]);
        $this->get($post->photoUrls()[0])->assertOk()->assertHeader('Content-Type', 'image/webp');
        $this->get('/community/photo/'.$post->id.'/0')->assertForbidden();
        // With a pull zone the photo comes from the edge, by a signed address.
        PlatformSetting::put('bunny_host', 'agri.b-cdn.net');
        PlatformSetting::putSecret('bunny_sign', 'sign-key');
        $to = $this->get($post->photoUrls(true)[0])->assertRedirect()->headers->get('Location');
        parse_str(parse_url($to, PHP_URL_QUERY), $q);
        $this->assertSame('HS256-'.rtrim(strtr(base64_encode(hash_hmac('sha256', parse_url($to, PHP_URL_PATH).$q['expires'], 'sign-key', true)), '+/', '-_'), '='), $q['token']);
        Shelf::delete([$path]);
        $this->assertSame([], $far);
    }

    public function test_a_failing_storage_loses_nothing(): void
    {
        Storage::fake();
        $this->bunny();
        Http::fake(['*' => Http::response('', 500)]);
        $path = Shelf::photo($this->busy(500, 400), 'community');
        $this->artisan('agriwyze:files');
        $this->assertTrue(Storage::exists($path));
        $this->assertStringContainsString('500', PlatformSetting::get('attention.photos'));
    }

    public function test_nothing_about_a_farm_goes_to_an_unconfirmed_address(): void
    {
        Mail::fake();
        $new = ['name' => 'Rudo Moyo', 'email' => 'rudo@example.test', 'password' => 'password123', 'farm' => 'Rudo Farm'];
        $this->post('/register', $new)->assertSessionHasErrors('terms');
        $this->post('/register', $new + ['terms' => '1'])->assertRedirect();
        $u = User::where('email', 'rudo@example.test')->first();
        $this->assertNull($u->email_verified_at);
        $this->assertNotNull($u->terms_at);
        $link = Mail::queued(Notice::class)->first()->render();
        preg_match('~(/confirm/\d+/\w+\?[^"]+)~', $link, $m);
        $url = html_entity_decode($m[1]);
        $this->get($url)->assertOk()->assertSee('Is this your address?');
        $this->assertNull($u->fresh()->email_verified_at); // opening alone is not enough
        $this->post($url)->assertOk()->assertSee('Thank you');
        $this->assertNotNull($u->fresh()->email_verified_at);
        $this->post(str_replace('/confirm/'.$u->id, '/confirm/999', $url))->assertForbidden();
    }

    public function test_policies_can_be_changed_and_never_carry_code(): void
    {
        $this->get('/privacy')->assertOk()->assertSee('What we keep')->assertDontSee('{brand}');
        $this->get('/terms')->assertOk()->assertSee('Buying and selling between members');
        [$u] = $this->farm();
        $u->forceFill(['is_super' => true])->save();
        $this->actingAs($u)->post('/platform/connections/legal', ['legal_privacy' => "## Ours\n<script>alert(1)</script>", 'legal_terms' => file_get_contents(resource_path('legal/terms.md'))])->assertSessionHasNoErrors();
        $this->get('/privacy')->assertSee('<h2>Ours</h2>', false)->assertDontSee('<script>alert', false);
        $this->assertNull(PlatformSetting::get('legal_terms'));
        $this->get('/platform/connections')->assertOk();
    }

    // ---- Notifications -------------------------------------------------------------
    public function test_the_letter_to_a_browser_matches_the_example_in_the_standard(): void
    {
        // RFC 8291, section 5.
        $x = '04'.'fe33f4ab0dea71914db55823f73b54948f41306d920732dbb9a59a53286482200e597a7b7bc260ba1c227998580992e93973002f3012a28ae8f06bbb78e5ec0f';
        $own = Push::raw('BP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A8');
        $this->assertSame($x, bin2hex($own));
        $d = Push::raw('yfWPiYE-n46HLnH0KqZOF1fJJU3MYrct3AELtAQ-oRw');
        $der = hex2bin('30770201010420').$d.hex2bin('a00a06082a8648ce3d030107a144034200').$own;
        $key = openssl_pkey_get_private("-----BEGIN EC PRIVATE KEY-----\n".chunk_split(base64_encode($der), 64)."-----END EC PRIVATE KEY-----\n");
        $sealed = Push::seal('When I grow up, I want to be a watermelon', Push::raw('BCVxsr7N_eNgVRqvHtD0zTZsEc6-VV-JvLexhqUzORcxaOzi6-AYWXvTBHm4bjyPjs7Vd8pZGH6SRpkNtoIAiw4'), Push::raw('BTBZMqHH6r4Tts7J_aSIgg'), Push::raw('DGv6ra1nlYgDCS1FRnbzlw'), $key);
        $this->assertSame('DGv6ra1nlYgDCS1FRnbzlwAAEABBBP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A_yl95bQpu6cVPTpK4Mqgkf1CXztLVBSt2Ks3oZwbuwXPXLWyouBWLVWGNWQexSgSxsj_Qulcy4a-fN', Push::b64($sealed));
    }

    public function test_devices_are_told_and_dead_ones_forgotten(): void
    {
        [$u, $farm] = $this->farm();
        $this->actingAs($u);
        $key = $this->getJson('/push/key')->assertOk()->json('key');
        $this->assertSame(65, strlen(Push::raw($key)));
        $web = ['kind' => 'web', 'address' => 'https://fcm.googleapis.com/fcm/send/abc', 'p256dh' => $key, 'auth' => Push::b64(random_bytes(16))];
        $this->postJson('/push/devices', $web)->assertOk();
        $this->postJson('/push/devices', ['address' => 'https://evil.example/x'] + $web)->assertStatus(422);
        $this->postJson('/push/devices', ['address' => 'https://fcm.googleapis.com.evil.example/x'] + $web)->assertStatus(422);
        $this->postJson('/push/devices', ['kind' => 'expo', 'address' => 'ExponentPushToken[abc-1]'])->assertOk();
        Http::fake(['exp.host/*' => Http::response(['data' => [['status' => 'error', 'details' => ['error' => 'DeviceNotRegistered']]]]), 'fcm.googleapis.com/*' => Http::response('', 201)]);
        Notify::send($u, 'warnings', 'House A is hot', '38 C', '/admin', $farm, true);
        Http::assertSent(function ($r) use ($key) {
            if (! str_contains($r->url(), 'fcm')) {
                return false;
            }
            // The signature must be one that the browser's service can check with our public key.
            preg_match('/^vapid t=([\w-]+)\.([\w-]+)\.([\w-]+), k=(.+)$/', $r->header('Authorization')[0], $m);
            $this->assertSame($key, $m[4]);
            $this->assertSame('https://fcm.googleapis.com', json_decode(Push::raw($m[2]))->aud);
            [$a, $b] = str_split(Push::raw($m[3]), 32);
            $int = fn ($n) => "\x02".chr(strlen($n = (ord(ltrim($n, "\0")[0]) > 127 ? "\0" : '').ltrim($n, "\0"))).$n;
            $der = "\x30".chr(strlen($int($a).$int($b))).$int($a).$int($b);
            $pem = "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode(hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200').Push::raw($key)), 64)."-----END PUBLIC KEY-----\n";

            return openssl_verify("$m[1].$m[2]", $der, $pem, OPENSSL_ALGO_SHA256) === 1 && $r->header('Content-Encoding')[0] === 'aes128gcm';
        });
        $this->assertSame(['web'], PushDevice::pluck('kind')->all()); // the phone removed the app
        $this->get('/admin/notifications')->assertOk()->assertSee('House A is hot');
        $this->assertSame(0, Bell::whereNull('read_at')->count());
    }

    public function test_choices_quiet_hours_and_roles_are_kept(): void
    {
        Queue::fake([SendPush::class]);
        [$u, $farm] = $this->farm();
        $this->use($farm);
        $book = User::create(['name' => 'Books', 'email' => 'b@example.test', 'password' => 'password123']);
        $farm->users()->attach($book->id, ['role' => 'accountant']);
        PushDevice::create(['user_id' => $u->id, 'kind' => 'expo', 'hash' => 'h', 'address' => 'ExponentPushToken[x]']);
        $this->travelTo(Carbon::parse('2027-02-03 22:30', 'Africa/Harare'));
        Notify::farm($farm, 'production', 'jobs', 'Feed');
        $this->assertSame([$u->id], Bell::pluck('user_id')->all());
        Queue::assertPushed(SendPush::class, fn ($j) => $j->delay?->format('Y-m-d H:i') === '2027-02-04 05:00');
        Alert::create(['level' => 'critical', 'title' => 'Fire']);
        Queue::assertPushed(SendPush::class, fn ($j) => $j->urgent && ! $j->delay);
        $this->actingAs($u)->post('/admin/notifications', ['topics' => ['money'], 'quiet_from' => '20:00', 'quiet_to' => '20:00'])->assertSessionHasNoErrors();
        $this->assertSame(0, Notify::send($u->fresh(), 'jobs', 'No'));
        $this->assertSame(1, Notify::send($u->fresh(), 'money', 'Yes', ref: 'once'));
        $this->assertSame(0, Notify::send($u->fresh(), 'money', 'Yes', ref: 'once'));
        $this->assertNull(Notify::quietUntil($u->fresh(), $farm));
    }

    public function test_the_day_is_told_once_at_its_time(): void
    {
        Queue::fake([SendPush::class]);
        $this->travelTo(Carbon::parse('2027-02-03 05:31', 'Africa/Harare'));
        [$u, $farm] = $this->farm();
        $this->use($farm);
        PushDevice::create(['user_id' => $u->id, 'kind' => 'web', 'hash' => 'h', 'address' => 'https://fcm.googleapis.com/x']);
        Task::create(['title' => 'Deworm', 'due_on' => today(), 'priority' => 'high']);
        Reminder::create(['title' => 'Feed the hens', 'time' => '06:00', 'repeat' => 'daily', 'starts_on' => today()]);
        $run = fn () => $this->artisan('agriwyze:notify')->assertSuccessful();
        $run();
        $run();
        $this->assertSame(['Today on '.$farm->name.': 2 jobs'], Bell::pluck('title')->all());
        $this->travelTo(Carbon::parse('2027-02-03 06:01', 'Africa/Harare'));
        $run();
        $run();
        $this->assertSame(1, Bell::where('title', '06:00 Feed the hens')->count());
        $this->travelTo(Carbon::parse('2027-02-03 17:31', 'Africa/Harare'));
        $run();
        $this->assertSame(1, Bell::where('title', '1 job still open today')->count());
        $this->artisan('agriwyze:notify --daily')->assertSuccessful();
    }

    public function test_a_comment_reaches_the_writer_but_not_someone_who_blocked_the_person(): void
    {
        [$a] = $this->farm('a@example.test');
        [$b] = $this->farm('b@example.test');
        Community::ensureTopics();
        $p = Post::create(['community_id' => Community::first()->id, 'user_id' => $a->id, 'kind' => 'question', 'body' => 'Why?']);
        $this->actingAs($b)->post("/admin/community/post/{$p->id}/comment", ['body' => 'Because'])->assertSessionHasNoErrors();
        $this->assertSame([$a->id], Bell::pluck('user_id')->all());
        DB::table('user_blocks')->insert(['user_id' => $a->id, 'blocked_id' => $b->id]);
        $this->post("/admin/community/post/{$p->id}/comment", ['body' => 'Again']);
        $this->assertSame(1, Bell::count());
        $this->actingAs($b)->get('/admin/bell/'.Bell::first()->id)->assertNotFound();
    }
}
