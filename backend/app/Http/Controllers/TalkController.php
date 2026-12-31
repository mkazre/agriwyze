<?php

namespace App\Http\Controllers;

use App\Jobs\Hear;
use App\Jobs\WaAnswer;
use App\Models\Account;
use App\Models\Cycle;
use App\Models\PlatformSetting;
use App\Models\Spoken;
use App\Services\Dictation;
use App\Services\Notify;
use App\Services\Speech;
use App\Services\Whatsapp;
use App\Support\Access;
use App\Support\CurrentFarm;
use App\Support\Shelf;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Records by speaking or typing one sentence, in the app and on WhatsApp. */
class TalkController extends Controller
{
    private function mine()
    {
        return Spoken::where('user_id', auth()->id());
    }

    public function index()
    {
        return view('admin.say', ['voice' => Speech::ready(), 'list' => $this->mine()->where('status', '!=', 'dropped')->latest('id')->limit(12)->get()]);
    }

    public function store(Request $request)
    {
        $d = $request->validate(['words' => 'nullable|string|max:1500', 'voice' => ['nullable', ...explode('|', Speech::RULE)]], ['voice.mimetypes' => 'This sound cannot be used. Please type it.']);
        if (blank($d['words'] ?? null) && ! $request->hasFile('voice')) {
            return back()->withErrors(['words' => 'Say or type what happened.']);
        }
        app(Access::class)->need('says');
        $path = null;
        if ($f = $request->file('voice')) {
            abort_unless(Speech::ready(), 422, 'Voice notes are not switched on yet.');
            $type = (string) $f->getMimeType();
            $ext = str_contains($type, 'ogg') ? 'ogg' : (str_contains($type, 'webm') ? 'webm' : (str_contains($type, 'wav') ? 'wav' : (str_contains($type, 'mpeg') ? 'mp3' : 'm4a')));
            Shelf::keep($path = 'voice/'.app(CurrentFarm::class)->id().'/'.Str::random(40).'.'.$ext, $f->get());
        }
        $s = Spoken::create(['user_id' => $request->user()->id, 'words' => $path ? null : $d['words'], 'voice' => $path, 'status' => 'queued']);
        Hear::dispatch($s->id);

        return redirect("/admin/say/{$s->id}");
    }

    public function show(int $id)
    {
        $s = $this->mine()->findOrFail($id);

        return view('admin.said', ['s' => $s, 'kinds' => Dictation::KINDS, 'values' => Dictation::VALUES, 'cycles' => Cycle::where('status', 'active')->orderBy('name')->get(), 'accounts' => Account::where('active', true)->orderBy('code')->get()]);
    }

    public function save(Request $request, int $id, Dictation $dictation)
    {
        $s = $this->mine()->findOrFail($id);
        $given = (array) $request->input('items', []);
        $items = [];
        foreach ($s->items ?? [] as $n => $i) {
            $new = (array) ($given[$n] ?? []);
            if (empty($new['use'])) {
                continue;
            }
            // The kind and the job stay as they were read. The rest is what the person sees and may change.
            $items[] = array_intersect_key($i, ['kind' => 1, 'task_id' => 1]) + array_intersect_key($new, $i + ['loss_kg' => 1]) + $i;
        }
        if (! $items) {
            return back()->withErrors(['items' => 'Tick at least one.']);
        }
        $items = array_map(fn ($i) => ['more' => filter_var($i['more'] ?? false, FILTER_VALIDATE_BOOL)] + $i, $items);
        $n = $dictation->save($s, $items);

        return redirect('/admin/say')->with('ok', $n === 1 ? 'Saved.' : "Saved, all $n.");
    }

    public function drop(int $id)
    {
        $s = $this->mine()->where('status', '!=', 'saved')->findOrFail($id);
        Shelf::delete([$s->voice]);
        $s->update(['status' => 'dropped', 'voice' => null]);

        return redirect('/admin/say')->with('ok', 'Not saved.');
    }

    // ---- WhatsApp -----------------------------------------------------------------------

    public function connect(Request $request)
    {
        abort_unless(Whatsapp::ready(), 422, 'WhatsApp is not switched on yet.');
        app(Access::class)->feature('whatsapp');

        return back()->with('wa_code', Whatsapp::code($request->user(), app(CurrentFarm::class)->id()));
    }

    public function choose(Request $request)
    {
        $d = $request->validate(['wa' => 'array', 'wa.*' => [Rule::in(array_keys(Notify::TOPICS))], 'farm' => ['nullable', Rule::exists('farm_user', 'farm_id')->where('user_id', $request->user()->id)]]);
        $u = $request->user();
        $u->forceFill(['notice_prefs' => ['wa' => array_values($d['wa'] ?? [])] + ($u->notice_prefs ?? []), 'wa_farm_id' => $d['farm'] ?? $u->wa_farm_id])->save();

        return back()->with('ok', 'Saved.');
    }

    public function leave(Request $request)
    {
        Whatsapp::unlink($request->user());

        return back()->with('ok', 'WhatsApp is no longer connected.');
    }

    /** Meta asks once, when the address is filled in. */
    public function hello(Request $request)
    {
        abort_unless($request->query('hub_mode') === 'subscribe' && ($v = PlatformSetting::get('wa_verify')) && hash_equals($v, (string) $request->query('hub_verify_token')), 403);

        return response((string) $request->query('hub_challenge'), 200, ['Content-Type' => 'text/plain']);
    }

    public function hook(Request $request, Whatsapp $w)
    {
        $secret = PlatformSetting::secret('wa_secret');
        abort_unless($secret && hash_equals('sha256='.hash_hmac('sha256', $request->getContent(), $secret), (string) $request->header('X-Hub-Signature-256')), 403);
        foreach ($w->take((array) json_decode($request->getContent(), true)) as $id) {
            WaAnswer::dispatch($id);
        }

        return response('ok');
    }
}
