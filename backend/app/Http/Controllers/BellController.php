<?php

namespace App\Http\Controllers;

use App\Models\Bell;
use App\Models\PushDevice;
use App\Services\Notify;
use App\Services\Push;
use App\Support\Instance;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The bell: what happened, and what a person wants to hear about. The same for farms, buyers and our own team. */
class BellController extends Controller
{
    private function mine(Request $r)
    {
        return Bell::shown($r->user()->id);
    }

    public function index(Request $request)
    {
        $list = $this->mine($request)->with('farm')->latest('id')->paginate(30);
        $view = view($this->look($request), ['list' => $list, 'layout' => $this->layout($request), 'base' => $this->base($request), 'topics' => Notify::TOPICS, 'me' => $request->user(), 'devices' => PushDevice::where('user_id', $request->user()->id)->get(), 'phone' => (bool) $request->attributes->get('phone')])->render();
        // Seen now. They were still marked as new on this page.
        $this->mine($request)->whereNull('read_at')->whereIn('id', $list->pluck('id'))->update(['read_at' => now()]);

        return response($view);
    }

    private function look(Request $r): string
    {
        return 'parts.bells-page';
    }

    private function base(Request $r): string
    {
        return $r->is('platform*') ? '/platform' : ($r->is('buyer*') ? '/buyer' : '/admin');
    }

    private function layout(Request $r): string
    {
        return $r->is('buyer*') ? 'layouts.buyer' : 'layouts.admin';
    }

    /** Opens the right farm first, for people who have several. */
    public function open(Request $request, int $id)
    {
        $b = Bell::where('user_id', $request->user()->id)->with('farm')->findOrFail($id);
        $b->update(['read_at' => now()]);
        $path = $b->path ?: $this->base($request);
        if ($b->farm && ! $request->attributes->get('phone')) {
            return redirect()->away(Instance::open($b->farm, $path));
        }

        return redirect($path);
    }

    public function save(Request $request)
    {
        $d = $request->validate(['topics' => 'array', 'topics.*' => [Rule::in(array_keys(Notify::TOPICS))], 'quiet_from' => 'required|date_format:H:i', 'quiet_to' => 'required|date_format:H:i']);
        $request->user()->forceFill(['notice_prefs' => ['wa' => $request->user()->notice_prefs['wa'] ?? ['jobs', 'warnings', 'market'], 'topics' => array_map(fn ($k) => in_array($k, $d['topics'] ?? [], true), array_combine(array_keys(Notify::TOPICS), array_keys(Notify::TOPICS))), 'quiet_from' => $d['quiet_from'], 'quiet_to' => $d['quiet_to']]])->save();

        return back()->with('ok', 'Saved.');
    }

    public function count(Request $request)
    {
        return ['new' => $this->mine($request)->whereNull('read_at')->count()];
    }

    // ---- Devices --------------------------------------------------------------------
    public function key()
    {
        return ['key' => Push::b64(Push::keys()[0])];
    }

    public function add(Request $request)
    {
        $d = $request->validate(['kind' => 'required|in:web,expo', 'address' => 'required|string|max:1500', 'p256dh' => 'required_if:kind,web|nullable|string|max:120', 'auth' => 'required_if:kind,web|nullable|string|max:60', 'name' => 'nullable|string|max:120']);
        abort_unless($d['kind'] === 'web' ? Push::known($d['address']) && strlen(Push::raw($d['p256dh'])) === 65 && strlen(Push::raw($d['auth'])) === 16 : preg_match('/^Expo(nent)?PushToken\[[\w-]+\]$/', $d['address']) === 1, 422, 'This device cannot receive notifications.');
        Push::add($request->user(), $d['kind'], $d['address'], $d['p256dh'] ?? null, $d['auth'] ?? null, $d['name'] ?? null);

        return ['ok' => true];
    }

    public function remove(Request $request)
    {
        Push::remove($request->user(), $request->validate(['address' => 'required|string|max:1500'])['address']);

        return ['ok' => true];
    }
}
