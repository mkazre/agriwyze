<?php

namespace App\Http\Controllers;

use App\Mail\Notice;
use App\Models\HelpMessage;
use App\Models\PlatformSetting;
use App\Models\Ticket;
use App\Services\Forum;
use App\Support\Access;
use App\Support\CurrentFarm;
use App\Support\Instance;
use App\Support\Shelf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/** Help tickets: a person asks, our team answers, all inside the product. */
class SupportController extends Controller
{
    private const BODY = ['body' => 'required|string|max:5000', 'photo' => 'nullable|'.Shelf::RULE];

    // ---- For customers ---------------------------------------------------------
    /** Your own tickets. The owner also sees those of the team. */
    private function mine(Request $r)
    {
        $at = app(CurrentFarm::class);

        return Ticket::where('farm_id', $at->id())->when(! $at->allows('settings'), fn ($q) => $q->where('user_id', $r->user()->id));
    }

    public function index(Request $request)
    {
        $list = $this->mine($request)->with('user')->latest('updated_at')->paginate(30);

        return $request->is('api/*')
            ? ['tickets' => $list->map(fn ($t) => $t->only('id', 'subject', 'status', 'unread') + ['label' => Ticket::STATUS[$t->status], 'ago' => $t->updated_at->diffForHumans()])]
            : view('admin.support', ['tickets' => $list, 'about' => $request->string('about')->limit(300)->value()]);
    }

    public function open(Request $request)
    {
        $d = $request->validate(self::BODY + ['subject' => 'nullable|string|max:160', 'about' => 'nullable|string|max:3000', 'thread' => 'nullable|uuid']);
        app(Access::class)->need('tickets');
        $context = isset($d['about']) ? 'About: '.$d['about'] : null;
        if (isset($d['thread'])) {
            // Our team sees what was already asked, so nobody has to repeat it.
            foreach (HelpMessage::where('thread', $d['thread'])->where('user_id', $request->user()->id)->orderBy('id')->take(20)->get() as $m) {
                $context .= "\n\nAsked: {$m->question}\nAgriwyze AI: {$m->answer}";
            }
        }
        $ticket = DB::transaction(function () use ($request, $d, $context) {
            $t = Ticket::create(['farm_id' => app(CurrentFarm::class)->id(), 'user_id' => $request->user()->id, 'subject' => Str::limit($d['subject'] ?? $d['body'], 150), 'context' => $context]);
            $this->add($t, $request, false);

            return $t;
        });
        \App\Services\Notify::team("New help ticket #{$ticket->id}", $ticket->subject, "/platform/tickets/{$ticket->id}");
        if ($to = PlatformSetting::get('email')) {
            Mail::to($to)->queue(new Notice("New help ticket #{$ticket->id}", [$ticket->subject, 'From '.$request->user()->name.', '.app(CurrentFarm::class)->farm->name.'.'], Instance::central("/platform/tickets/{$ticket->id}"), 'Open the ticket'));
        }
        $said = 'Your ticket is with our team. The answer will appear here, and we will email you.';

        return $request->expectsJson() || $request->is('api/*') ? response()->json(['id' => $ticket->id, 'message' => $said], 201) : redirect("/admin/support/{$ticket->id}")->with('ok', $said);
    }

    private function add(Ticket $t, Request $r, bool $staff): void
    {
        $photo = $r->file('photo');
        if ($photo && ! $staff) {
            app(Access::class)->need('storage_mb', 0.2);
        }
        $t->messages()->create(['user_id' => $r->user()->id, 'staff' => $staff, 'body' => $r->input('body'), 'photo' => $photo ? Forum::storePhoto($photo) : null]);
    }

    public function show(Request $request, int $id)
    {
        $t = $this->mine($request)->with('messages.user')->findOrFail($id);
        if ($t->unread && $t->user_id === $request->user()->id) {
            Ticket::whereKey($t->id)->toBase()->update(['unread' => false]);
        }

        return $request->is('api/*')
            ? $t->only('id', 'subject', 'status') + ['label' => Ticket::STATUS[$t->status], 'messages' => $t->messages->map(fn ($m) => $m->only('id', 'body', 'staff') + ['from' => $m->staff ? config('farm.brand').' team' : $m->user->name, 'ago' => $m->created_at->diffForHumans(), 'photo' => $m->photo ? "support/{$t->id}/photo/{$m->id}" : null])]
            : view('admin.ticket', ['t' => $t]);
    }

    public function reply(Request $request, int $id)
    {
        $t = $this->mine($request)->findOrFail($id);
        if ($request->boolean('close')) {
            $t->update(['status' => 'closed', 'unread' => false]);

            return $request->is('api/*') ? ['ok' => true] : redirect('/admin/support')->with('ok', 'Closed. We are glad it is solved.');
        }
        $request->validate(self::BODY);
        $this->add($t, $request, false);
        $t->update(['status' => 'open']);
        $t->touch();

        return $request->is('api/*') ? ['ok' => true] : back()->with('ok', 'Sent.');
    }

    public function photo(Request $request, int $id, int $message)
    {
        return Shelf::show($this->mine($request)->findOrFail($id)->messages()->findOrFail($message)->photo ?? abort(404));
    }

    // ---- For our team -------------------------------------------------------------
    public function inbox(Request $request)
    {
        $status = array_key_exists($request->query('status', 'open'), Ticket::STATUS) ? $request->query('status', 'open') : 'open';

        // The person who has waited longest comes first.
        return view('platform.tickets', ['status' => $status, 'counts' => Ticket::selectRaw('status, COUNT(*) AS n')->groupBy('status')->pluck('n', 'status'), 'tickets' => Ticket::with(['user', 'farm.subscription.package'])->where('status', $status)->orderBy('updated_at', $status === 'open' ? 'asc' : 'desc')->paginate(40)->withQueryString()]);
    }

    public function read(int $id)
    {
        return view('platform.ticket', ['t' => Ticket::with(['messages.user', 'user', 'farm.subscription.package'])->findOrFail($id)]);
    }

    public function answer(Request $request, int $id)
    {
        $t = Ticket::with(['user', 'farm'])->findOrFail($id);
        if ($request->boolean('close')) {
            $t->update(['status' => 'closed']);

            return redirect('/platform/tickets')->with('ok', 'Closed.');
        }
        $request->validate(self::BODY);
        $this->add($t, $request, true);
        $t->update(['status' => 'answered', 'unread' => true]);
        $t->touch();
        \App\Services\Notify::send($t->user, 'help', 'We answered your question', $request->input('body'), "/admin/support/{$t->id}", $t->farm);
        Mail::to($t->user->email)->queue(new Notice('We answered your question', [$t->subject, Str::limit($request->input('body'), 600)], Instance::url($t->farm, "/admin/support/{$t->id}"), 'Read and reply'));

        return redirect('/platform/tickets')->with('ok', "Answer sent to {$t->user->name}.");
    }

    public function staffPhoto(int $id, int $message)
    {
        return Shelf::show(Ticket::findOrFail($id)->messages()->findOrFail($message)->photo ?? abort(404));
    }
}
