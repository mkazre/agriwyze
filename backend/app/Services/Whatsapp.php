<?php

namespace App\Services;

use App\Jobs\Hear;
use App\Jobs\ReadReceipt;
use App\Models\Farm;
use App\Models\PlatformSetting;
use App\Models\Receipt;
use App\Models\Spoken;
use App\Models\Task;
use App\Models\User;
use App\Support\Access;
use App\Support\CurrentFarm;
use App\Support\Shelf;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/** Our WhatsApp number: sends what people asked to hear, and writes down what they send us. */
class Whatsapp
{
    private const API = 'https://graph.facebook.com/v27.0';

    private const HELP = "You can write or say:\n- Collected 42 eggs\n- Paid 30 dollars for feed\n- Remind me to vaccinate on Friday\n- JOBS: what to do today\n- DONE 2: job number 2 is done\n- FARM: change to another farm\n- STOP: no more messages\nSend a photo of a receipt and we read it.";

    public static function ready(): bool
    {
        return PlatformSetting::get('wa_phone_id') && PlatformSetting::secret('wa_token') && PlatformSetting::secret('wa_secret') && PlatformSetting::get('wa_number');
    }

    public static function digits(string $number): string
    {
        return preg_replace('/\D/', '', $number);
    }

    /** A code this person sends from their own WhatsApp, which proves the number is theirs. */
    public static function code(User $u, ?int $farm): string
    {
        do {
            $code = (string) random_int(100000, 999999);
        } while (! Cache::add("wa-code:$code", [$u->id, $farm], now()->addMinutes(20)));

        return $code;
    }

    public static function unlink(User $u): void
    {
        $u->forceFill(['wa_number' => null, 'wa_farm_id' => null, 'wa_seen_at' => null])->save();
    }

    // ---- Sending ----------------------------------------------------------------------

    /** Free text may only follow within a day of the person's last message. After that Meta wants the approved template. */
    public function send(string $number, string $text, ?User $u = null, ?int $farm = null, bool $open = true): bool
    {
        if (! self::ready()) {
            return false;
        }
        $text = Str::limit($text, 3500);
        if ($open) {
            $what = ['type' => 'text', 'text' => ['body' => $text]];
        } elseif ($name = PlatformSetting::get('wa_template')) {
            $line = Str::limit(trim(preg_replace('/\s*\n+\s*/', '. ', preg_replace('/ {2,}/', ' ', $text))), 900);
            $what = ['type' => 'template', 'template' => ['name' => $name, 'language' => ['code' => PlatformSetting::get('wa_language') ?: 'en'], 'components' => [['type' => 'body', 'parameters' => [['type' => 'text', 'text' => $line]]]]]];
        } else {
            return false;
        }
        $r = Http::timeout(25)->withToken(PlatformSetting::secret('wa_token'))->post(self::API.'/'.PlatformSetting::get('wa_phone_id').'/messages', ['messaging_product' => 'whatsapp', 'recipient_type' => 'individual', 'to' => self::digits($number)] + $what);
        $ok = $r->successful();
        DB::table('wa_messages')->insert(['wa_id' => $r->json('messages.0.id'), 'user_id' => $u?->id, 'farm_id' => $farm, 'number' => self::digits($number), 'way' => 'out', 'kind' => $what['type'], 'body' => $text, 'status' => $ok ? 'sent' : 'failed', 'error' => $ok ? null : Str::limit((string) $r->json('error.message', "Answer {$r->status()}"), 190), 'created_at' => now(), 'updated_at' => now()]);
        if (! $ok && ($r->serverError() || $r->status() === 429)) {
            $r->throw();
        }

        return $ok;
    }

    public static function open(User $u): bool
    {
        return $u->wa_seen_at && now()->parse($u->wa_seen_at)->gt(now()->subHours(23)->subMinutes(50));
    }

    public function test(string $to): string
    {
        if (! self::ready()) {
            throw new RuntimeException('Fill in the number, its ID, the access token and the app secret first.');
        }
        // A person who never wrote to us can only get a template.
        $ok = $this->send($to, 'This is a test from '.config('farm.brand').'. WhatsApp works.', null, null, ! PlatformSetting::get('wa_template'));
        if (! $ok) {
            throw new RuntimeException('WhatsApp said: '.DB::table('wa_messages')->where('way', 'out')->latest('id')->value('error'));
        }

        return 'WhatsApp took the message. Look at that phone. Without a template it only arrives if that phone wrote to us in the last 24 hours.';
    }

    // ---- What people send us ----------------------------------------------------------------

    /** Keeps the messages of one call from Meta, and gives the ids of new ones. The same message can come more than once. */
    public function take(array $call): array
    {
        $new = [];
        foreach ($call['entry'] ?? [] as $e) {
            foreach ($e['changes'] ?? [] as $c) {
                $v = $c['value'] ?? [];
                if (($v['metadata']['phone_number_id'] ?? null) !== PlatformSetting::get('wa_phone_id')) {
                    continue;
                }
                foreach ($v['messages'] ?? [] as $m) {
                    $kind = (string) ($m['type'] ?? 'other');
                    $ok = DB::table('wa_messages')->insertOrIgnore(['wa_id' => $m['id'], 'number' => self::digits((string) $m['from']), 'way' => 'in', 'kind' => Str::limit($kind, 12, ''), 'body' => Str::limit((string) (($m['text']['body'] ?? null) ?: $m['button']['text'] ?? $m['image']['caption'] ?? $m['document']['caption'] ?? ''), 2000), 'media' => $m[$kind]['id'] ?? null, 'status' => 'new', 'created_at' => now(), 'updated_at' => now()]);
                    if ($ok) {
                        $new[] = (int) DB::table('wa_messages')->where('wa_id', $m['id'])->value('id');
                    }
                }
                foreach ($v['statuses'] ?? [] as $s) {
                    DB::table('wa_messages')->where('wa_id', $s['id'] ?? '')->where('way', 'out')->update(['status' => Str::limit((string) ($s['status'] ?? ''), 12, ''), 'error' => isset($s['errors'][0]['title']) ? Str::limit($s['errors'][0]['title'], 190) : null, 'updated_at' => now()]);
                }
            }
        }

        return $new;
    }

    public function answer(int $id): void
    {
        if (DB::table('wa_messages')->where('id', $id)->where('status', 'new')->update(['status' => 'read', 'updated_at' => now()]) !== 1) {
            return;
        }
        $m = DB::table('wa_messages')->find($id);
        $text = trim((string) $m->body);
        $u = User::where('wa_number', $m->number)->first();
        if (preg_match('/^(?:join\s*)?(\d{6})$/i', $text, $c) && (! $u || stripos($text, 'join') === 0)) {
            $this->join($m->number, $c[1]);

            return;
        }
        if (! $u) {
            if (RateLimiter::attempt("wa-new:{$m->number}", 1, fn () => true, 86400)) {
                $this->send($m->number, 'Hello, this is '.config('farm.brand').". We do not know this number yet. Open Notifications in the app, choose Connect WhatsApp, and send us the code you see there.");
            }

            return;
        }
        $u->forceFill(['wa_seen_at' => now()])->save();
        $farm = $u->farms()->whereKey($u->wa_farm_id)->first() ?? $u->farms()->where('kind', 'farm')->first();
        DB::table('wa_messages')->where('id', $id)->update(['user_id' => $u->id, 'farm_id' => $farm?->id]);
        if (preg_match('/^(stop|leave|unsubscribe)$/i', $text)) {
            $this->send($m->number, 'You will get no more messages from us here. To start again, choose Connect WhatsApp in the app.', $u);
            self::unlink($u);

            return;
        }
        if (! $farm) {
            $this->send($m->number, 'Your account has no farm yet. Start one in the app.', $u);

            return;
        }
        $at = app(CurrentFarm::class);
        [$before, $role, $who] = [$at->farm, $at->role, Auth::user()];
        $at->set($farm, $farm->pivot->role);
        Auth::setUser($u);
        try {
            $said = $this->act($m, $text, $u, $farm);
        } catch (ValidationException $e) {
            $said = collect($e->errors())->flatten()->first();
        } catch (\App\Exceptions\Locked $e) {
            $said = $e->getMessage() ?: 'This is not in your package.';
        } catch (RuntimeException $e) {
            report($e);
            $said = 'That did not work just now. Please try again in a while.';
        } finally {
            $at->set($before, $role);
            $who ? Auth::setUser($who) : Auth::forgetUser();
        }
        if ($said) {
            $this->send($m->number, $said, $u, $farm->id);
        }
    }

    private function join(string $number, string $code): void
    {
        if (! RateLimiter::attempt("wa-code:$number", 6, fn () => true, 3600)) {
            return;
        }
        $found = Cache::pull("wa-code:$code");
        $u = $found ? User::find($found[0]) : null;
        if (! $u) {
            $this->send($number, 'That code is not right, or it is older than 20 minutes. Make a new one in the app.');

            return;
        }
        DB::transaction(function () use ($u, $number, $found) {
            User::where('wa_number', $number)->whereKeyNot($u->id)->update(['wa_number' => null, 'wa_farm_id' => null, 'wa_seen_at' => null]);
            $u->forceFill(['wa_number' => $number, 'wa_farm_id' => $found[1], 'wa_seen_at' => now()])->save();
        });
        $this->send($number, "Welcome, {$u->shownName()}. This WhatsApp now belongs to your ".config('farm.brand')." account.\n\n".self::HELP, $u, $found[1]);
    }

    private function act(object $m, string $text, User $u, Farm $farm): ?string
    {
        $can = app(Access::class);
        if (! $can->has('whatsapp')) {
            return "WhatsApp is not in the package of {$farm->name}.";
        }
        if (in_array($can->state(), ['ended', 'suspended'], true)) {
            return "The package of {$farm->name} has ended, so nothing can be saved. Open Billing in the app.";
        }
        $word = strtolower(trim($text, " .!\n"));
        if ($m->kind === 'image' || ($m->kind === 'document' && $m->media)) {
            return $this->photo($m, $text, $u, $can);
        }
        if ($m->kind === 'audio') {
            $can->feature('say');
            $can->need('says');
            if (! Speech::ready()) {
                return 'We cannot listen to voice notes yet. Please type it.';
            }
            [$bytes, $mime] = $this->media($m->media);
            $path = 'voice/'.$farm->id.'/'.Str::random(40).(str_contains($mime, 'ogg') ? '.ogg' : '.m4a');
            Shelf::keep($path, $bytes);
            Hear::dispatch(Spoken::create(['user_id' => $u->id, 'source' => 'whatsapp', 'voice' => $path, 'status' => 'queued'])->id);

            return null;
        }
        if (! in_array($m->kind, ['text', 'button'], true) || $text === '') {
            return 'We can read text, voice notes and photos of receipts. '.self::HELP;
        }
        $wait = Spoken::where('user_id', $u->id)->where('source', 'whatsapp')->where('status', 'ready')->where('updated_at', '>', now()->subDay())->latest('id')->first();
        if (preg_match('/^(yes|y|ok|okay|save|ehe|hongu|yebo)$/', $word)) {
            if (! $wait || ! $wait->items) {
                return 'There is nothing waiting to be saved.';
            }
            $n = app(Dictation::class)->save($wait, $wait->items);

            return $n === 1 ? 'Saved.' : "Saved, all $n.";
        }
        if (preg_match('/^(no|n|cancel|aiwa|kwete|hayi|cha)$/', $word)) {
            $wait?->update(['status' => 'dropped']);

            return $wait ? 'Not saved. Say it again in other words, or write it in the app.' : 'Nothing was waiting.';
        }
        if (in_array($word, ['help', 'menu', 'hi', 'hello', 'hesi', 'mhoro', 'sawubona'], true)) {
            return "Hello {$u->shownName()}, you are on {$farm->name}.\n\n".self::HELP;
        }
        if (in_array($word, ['jobs', 'job', 'today', 'tasks'], true)) {
            return $this->jobs($u, $farm);
        }
        if (preg_match('/^done\s+(\d{1,2})$/', $word, $c)) {
            $id = Cache::get("wa-jobs:{$u->id}:{$farm->id}")[$c[1] - 1] ?? null;
            $t = $id ? Task::with('item')->find($id) : null;
            if (! $t) {
                return 'We do not know that number. Send JOBS to see the list.';
            }
            if (! Dictation::can('done')) {
                return 'Your role cannot tick off jobs.';
            }
            app(Programme::class)->complete($t);

            return "Done: {$t->title}. Well kept up.";
        }
        if (preg_match('/^farms?(?:\s+(\d{1,2}))?$/', $word, $c)) {
            $all = $u->farms()->where('kind', 'farm')->orderBy('farms.id')->get();
            if ($to = $all[($c[1] ?? 0) - 1] ?? null) {
                $u->forceFill(['wa_farm_id' => $to->id])->save();

                return "You are now on {$to->name}.";
            }

            return "Your farms:\n".$all->map(fn ($f, $i) => ($i + 1).'. '.$f->name.($f->id === $farm->id ? ' (now)' : ''))->implode("\n")."\nSend FARM and the number to change.";
        }
        $can->feature('say');
        $can->need('says');
        $wait?->update(['status' => 'dropped']);
        Hear::dispatch(Spoken::create(['user_id' => $u->id, 'source' => 'whatsapp', 'words' => $text, 'status' => 'queued'])->id);

        return null;
    }

    private function jobs(User $u, Farm $farm): string
    {
        if (! app(CurrentFarm::class)->allows('production')) {
            return 'Your role has no jobs on this farm.';
        }
        $list = Task::whereNull('completed_at')->whereDate('due_on', '<=', today())->orderBy('due_on')->limit(15)->get();
        Cache::put("wa-jobs:{$u->id}:{$farm->id}", $list->pluck('id')->all(), now()->addDay());

        return $list->isEmpty() ? "No open jobs today on {$farm->name}." : "Jobs on {$farm->name}:\n".$list->map(fn ($t, $i) => ($i + 1).'. '.$t->title.($t->due_on->isToday() ? '' : ' (since '.$t->due_on->format('j M').')'))->implode("\n")."\nSend DONE and the number when it is done.";
    }

    private function photo(object $m, string $text, User $u, Access $can): string
    {
        if (preg_match('/\b(sick|ill|doctor|disease|dying|spots?|wound|pest)\b/i', $text)) {
            return 'For a sick plant or animal, please use Doctor in the app. It asks a few questions that matter. If it is urgent, call your vet now.';
        }
        $can->feature('receipts');
        $can->need('receipts');
        [$bytes, $mime] = $this->media($m->media);
        $file = tempnam(sys_get_temp_dir(), 'wa');
        try {
            file_put_contents($file, $bytes);
            $mark = hash('sha256', $bytes);
            if (Receipt::where('mark', $mark)->where('status', '!=', 'dropped')->exists()) {
                return 'You sent this photo before. It is under Receipts in the app.';
            }
            $path = Shelf::paper(new UploadedFile($file, 'receipt.'.($mime === 'application/pdf' ? 'pdf' : 'jpg'), $mime, null, true), 'receipts/'.app(CurrentFarm::class)->id(), 'papers');
        } catch (ValidationException) {
            return 'We could not open that. Please send it as a photo or a PDF.';
        } finally {
            @unlink($file);
        }
        $r = Receipt::create(['user_id' => $u->id, 'mark' => $mark, 'note' => Str::limit($text, 290) ?: null, 'status' => 'queued', 'papers' => [$path]]);
        ReadReceipt::dispatch($r->farm_id, $r->id);

        return 'Thank you. We are reading your receipt. Then check it under Receipts in the app, and it goes into your books.';
    }

    /** @return array{0: string, 1: string} bytes and type */
    private function media(?string $id): array
    {
        $http = fn () => Http::timeout(40)->withToken(PlatformSetting::secret('wa_token'));
        $about = $http()->get(self::API.'/'.rawurlencode((string) $id))->throw();
        // Our token goes along, so only to Meta's own addresses.
        $host = (string) parse_url((string) $about->json('url'), PHP_URL_HOST);
        if (! preg_match('/(^|\.)(fbcdn\.net|fbsbx\.com|facebook\.com|whatsapp\.net)$/', $host) || (int) $about->json('file_size') > 12_000_000) {
            throw new RuntimeException('That file cannot be used.');
        }

        return [$http()->withUserAgent('Agriwyze/1.0')->get($about->json('url'))->throw()->body(), (string) strtok((string) $about->json('mime_type'), ';')];
    }

    /** After a message was turned into records: ask if they are right. */
    public function understood(Spoken $s): void
    {
        $u = $s->user;
        if (! $u?->wa_number) {
            return;
        }
        $text = match (true) {
            $s->status === 'failed' => $s->error,
            ! $s->items => $s->answer,
            default => null,
        };
        if ($text === null) {
            $ask = collect($s->items)->map(fn ($i) => Dictation::missing($i))->filter()->first();
            $list = collect($s->items)->map(fn ($i, $n) => ($n + 1).'. '.Dictation::line($i))->implode("\n");
            if ($ask) {
                $s->update(['status' => 'dropped']);
            }
            $text = ($s->words && DB::table('wa_messages')->where('user_id', $u->id)->where('way', 'in')->latest('id')->value('kind') === 'audio' ? "We heard: \"{$s->words}\"\n\n" : '').($ask ? "We understood:\n$list\n\n".($s->answer ?: $ask).' Please send it again with that in it.' : "Shall we save this?\n$list\n\nSend YES or NO.");
        }
        $this->send($u->wa_number, $text, $u, $s->farm_id, self::open($u));
    }
}
