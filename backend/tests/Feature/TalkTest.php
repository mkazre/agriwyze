<?php

namespace Tests\Feature;

use App\Models\Cycle;
use App\Models\DailyRecord;
use App\Models\JournalEntry;
use App\Models\PlatformSetting;
use App\Models\Receipt;
use App\Models\Spoken;
use App\Models\Task;
use App\Models\User;
use App\Services\Claude;
use App\Services\Dictation;
use App\Services\Notify;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TalkTest extends TestCase
{
    private function mind(array $items, string $answer = ''): object
    {
        $blank = ['batch' => '', 'date' => '', 'more' => false, 'quantity_kg' => -1, 'loss_kg' => -1, 'amount' => -1, 'heading' => '', 'paid_with' => 'unknown', 'title' => '', 'job' => '', 'time' => '', 'repeat' => 'once'] + array_map(fn () => -1, Dictation::VALUES);
        $fake = new class(['items' => array_map(fn ($i) => $i + $blank, $items), 'answer' => $answer]) extends Claude
        {
            public string $seen = '';

            public function __construct(public array $answer) {}

            public function json(string $feature, string $system, array $content, array $schema): array
            {
                $this->seen = $content[0]['text'];

                return $this->answer;
            }
        };
        $this->app->instance(Claude::class, $fake);

        return $fake;
    }

    private function hens($user, $farm): Cycle
    {
        $this->use($farm);

        return Cycle::create(['enterprise' => 'layers', 'name' => 'Hens A', 'status' => 'active', 'started_on' => today()->subDays(200), 'quantity' => 100]);
    }

    public function test_a_typed_sentence_becomes_records_only_after_a_yes(): void
    {
        [$user, $farm] = $this->farm();
        $c = $this->hens($user, $farm);
        DailyRecord::create(['cycle_id' => $c->id, 'date' => today(), 'eggs' => 30]);
        $t = Task::create(['title' => 'Clean drinkers', 'due_on' => today()]);
        $ai = $this->mind([['kind' => 'record', 'batch' => (string) $c->id, 'eggs' => 42, 'deaths' => 2, 'more' => true], ['kind' => 'money_out', 'amount' => 30, 'heading' => '5000', 'title' => 'Feed'], ['kind' => 'done', 'job' => (string) $t->id], ['kind' => 'done', 'job' => '9999'], ['kind' => 'reminder', 'title' => 'Vaccinate', 'time' => '25:99']]);
        $this->actingAs($user)->post('/admin/say', ['words' => '42 eggs more, two died, paid 30 for feed, drinkers done'])->assertRedirect();
        $s = Spoken::first();
        $this->assertSame('ready', $s->status);
        $this->assertStringContainsString('Hens A', $ai->seen);
        $this->assertCount(4, $s->items, 'A job that does not exist is dropped.');
        $this->assertSame(1, DailyRecord::count());
        $this->assertSame(30, (int) DailyRecord::first()->eggs);
        $this->get("/admin/say/{$s->id}")->assertOk()->assertSee('Eggs collected')->assertDontSee('Culled');
        $yes = array_map(fn ($i) => ['use' => 1], $s->items);
        $yes[1]['amount'] = '28.50';
        unset($yes[3]['use']);
        $this->post("/admin/say/{$s->id}", ['items' => $yes])->assertRedirect('/admin/say')->assertSessionHasNoErrors();
        $r = DailyRecord::first();
        $this->assertSame([72, 2], [(int) $r->eggs, (int) $r->deaths]);
        $this->assertSame(28.5, (float) JournalEntry::where('memo_kind', 'cash')->first()->lines()->sum('debit'));
        $this->assertNotNull($t->fresh()->completed_at);
        $this->assertDatabaseCount('reminders', 0);
        $this->post("/admin/say/{$s->id}", ['items' => $yes])->assertSessionHasErrors('items');
        $this->assertSame(72, (int) DailyRecord::first()->eggs);
    }

    public function test_a_worker_cannot_speak_money_and_voice_is_written_down_then_deleted(): void
    {
        Storage::fake();
        [$user, $farm] = $this->farm();
        $c = $this->hens($user, $farm);
        $w = User::create(['name' => 'W', 'email' => 'w@example.test', 'password' => 'password123']);
        $w->forceFill(['email_verified_at' => now()])->save();
        $farm->users()->attach($w, ['role' => 'worker']);
        PlatformSetting::put('speech_url', 'https://speech.example/v1/audio/transcriptions');
        PlatformSetting::putSecret('speech_key', 'k');
        Http::fake(['speech.example/*' => Http::response(['text' => 'Collected twelve eggs'])]);
        $ai = $this->mind([['kind' => 'record', 'batch' => (string) $c->id, 'eggs' => 12]]);
        $wav = 'RIFF'.pack('V', 36 + 3200).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, 16000, 32000, 2, 16).'data'.pack('V', 3200).str_repeat("\0", 3200);
        $this->actingAs($w)->post('/admin/say', ['voice' => UploadedFile::fake()->createWithContent('v.wav', $wav)])->assertSessionHasNoErrors()->assertRedirect();
        $s = Spoken::withoutGlobalScopes()->first();
        $this->assertSame(['ready', 'Collected twelve eggs', null], [$s->status, $s->words, $s->voice]);
        $this->assertSame([], Storage::allFiles('voice'));
        $this->assertStringNotContainsString('money_out', $ai->seen);
        // Even a changed form cannot write money.
        $s->update(['items' => [['kind' => 'money_out', 'amount' => 5, 'account_id' => 1, 'cash_id' => 1, 'memo' => 'x', 'date' => today()->toDateString()]]]);
        $this->post("/admin/say/{$s->id}", ['items' => [['use' => 1]]])->assertSessionHasErrors('items');
        $this->actingAs($user)->get("/admin/say/{$s->id}")->assertNotFound();
        $this->get('/admin/say')->assertOk()->assertSee('Voice note');
    }

    // ---- WhatsApp --------------------------------------------------------------------

    private function wire(): void
    {
        foreach (['wa_phone_id' => '12345', 'wa_number' => '+263 77 000 0000', 'wa_template' => 'farm_update', 'wa_verify' => 'v-token'] as $k => $v) {
            PlatformSetting::put($k, $v);
        }
        PlatformSetting::putSecret('wa_token', 'tok');
        PlatformSetting::putSecret('wa_secret', 'app-secret');
        $jpg = UploadedFile::fake()->image('r.jpg', 500, 700)->get();
        Http::fake(['graph.facebook.com/v27.0/12345/messages' => fn () => Http::response(['messages' => [['id' => 'out-'.uniqid()]]]), 'graph.facebook.com/v27.0/m1' => Http::response(['url' => 'https://lookaside.fbsbx.com/x', 'mime_type' => 'image/jpeg', 'file_size' => 1000]), 'graph.facebook.com/v27.0/bad' => Http::response(['url' => 'https://evil.example/x', 'mime_type' => 'image/jpeg']), 'lookaside.fbsbx.com/*' => Http::response($jpg)]);
    }

    private function wa(string $text, array $more = [], ?string $id = null, string $from = '263771234567')
    {
        $body = json_encode(['entry' => [['changes' => [['value' => ['metadata' => ['phone_number_id' => '12345'], 'messages' => [$more + ['from' => $from, 'id' => $id ?? 'in-'.uniqid(), 'type' => 'text', 'text' => ['body' => $text]]]]]]]]]);

        return $this->call('POST', '/hooks/whatsapp', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, 'app-secret')], $body);
    }

    private function last(): string
    {
        return (string) DB::table('wa_messages')->where('way', 'out')->latest('id')->value('body');
    }

    public function test_whatsapp_links_with_a_code_and_writes_records_after_yes(): void
    {
        Storage::fake();
        $this->wire();
        [$user, $farm] = $this->farm();
        $c = $this->hens($user, $farm);
        $this->get('/hooks/whatsapp?hub_mode=subscribe&hub_verify_token=v-token&hub_challenge=77')->assertOk()->assertSee('77');
        $this->get('/hooks/whatsapp?hub_mode=subscribe&hub_verify_token=no&hub_challenge=77')->assertForbidden();
        $this->postJson('/hooks/whatsapp', ['entry' => []])->assertForbidden();

        $this->wa('hello')->assertOk();
        $this->assertStringContainsString('do not know this number', $this->last());
        $this->actingAs($user)->from('/admin/notifications')->post('/admin/whatsapp/connect')->assertRedirect();
        $code = session('wa_code');
        $this->get('/admin/notifications')->assertSee("JOIN {$code}");
        auth()->logout();
        $this->wa('JOIN 000000');
        $this->assertNull($user->fresh()->wa_number);
        $this->wa("join {$code}");
        $this->assertSame('263771234567', $user->fresh()->wa_number);

        $this->mind([['kind' => 'record', 'batch' => (string) $c->id, 'eggs' => 42]]);
        $this->wa('collected 42 eggs', [], 'same-id');
        $this->wa('collected 42 eggs', [], 'same-id');
        $this->use($farm);
        $this->assertSame(1, Spoken::count(), 'The same message twice counts once.');
        $this->assertStringContainsString('Eggs collected 42 [Hens A]', $this->last());
        $this->assertSame(0, DailyRecord::count());
        $this->wa('Yes');
        $this->use($farm);
        $this->assertSame(42, (int) DailyRecord::first()->eggs);
        $this->assertSame($user->id, DailyRecord::first()->user_id);
        $this->wa('yes');
        $this->assertStringContainsString('nothing waiting', $this->last());

        $this->use($farm);
        $t = Task::create(['title' => 'Clean drinkers', 'due_on' => today()]);
        $this->wa('jobs');
        $this->assertStringContainsString('1. Clean drinkers', $this->last());
        $this->wa('done 1');
        $this->use($farm);
        $this->assertNotNull($t->fresh()->completed_at);
        $this->wa('', ['type' => 'image', 'image' => ['id' => 'm1', 'caption' => 'feed']]);
        $this->use($farm);
        $this->assertSame('feed', Receipt::first()->note);
        $this->wa('', ['type' => 'image', 'image' => ['id' => 'bad']]);
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'evil.example'));
        $this->wa('stop');
        $this->assertNull($user->fresh()->wa_number);
    }

    public function test_notices_go_out_as_text_or_template_and_within_the_limit(): void
    {
        $this->wire();
        [$user, $farm] = $this->farm();
        $user->forceFill(['wa_number' => '263771234567', 'wa_farm_id' => $farm->id, 'wa_seen_at' => now(), 'notice_prefs' => ['quiet_from' => '00:00', 'quiet_to' => '00:00']])->save();
        Notify::farm($farm, null, 'warnings', 'Stock is low', "Feed\nis nearly gone.", '/admin/stock');
        Http::assertSent(fn ($r) => ($r['type'] ?? '') === 'text' && $r['to'] === '263771234567' && $r->hasHeader('Authorization', 'Bearer tok'));
        Notify::farm($farm, null, 'community', 'Not asked for', 'x', '/admin');
        $this->assertSame(1, DB::table('wa_messages')->count());
        $user->forceFill(['wa_seen_at' => now()->subDays(2)])->save();
        Notify::farm($farm, null, 'warnings', 'Stock is low', "Feed\nis nearly gone.", '/admin/stock');
        Http::assertSent(fn ($r) => ($r['type'] ?? '') === 'template' && ! str_contains($r['template']['components'][0]['parameters'][0]['text'], "\n"));
        $p = \App\Models\Package::where('slug', 'enterprise')->first();
        $p->update(['everything' => false, 'limits' => ['wa_messages' => 2] + ($p->limits ?? [])]);
        app(\App\Support\Access::class)->forget();
        Notify::farm($farm, null, 'warnings', 'Third', 'x', '/admin/stock');
        $this->assertSame(2, DB::table('wa_messages')->count());
        $this->actingAs($user)->post('/admin/whatsapp', ['wa' => []])->assertSessionHasNoErrors();
        $this->assertSame([], $user->fresh()->notice_prefs['wa']);
    }
}
