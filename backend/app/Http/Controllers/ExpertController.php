<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\BookingNote;
use App\Models\Cycle;
use App\Models\DailyRecord;
use App\Models\Diagnosis;
use App\Models\Expert;
use App\Models\Task;
use App\Models\Treatment;
use App\Services\Market;
use App\Services\Notify;
use App\Support\Access;
use App\Support\CurrentFarm;
use App\Support\Hq;
use App\Support\Place;
use App\Support\Shelf;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Vets and agronomists. A farm asks, the expert answers at their own desk, and the farm pays the expert. */
class ExpertController extends Controller
{
    public function __construct(private CurrentFarm $at) {}

    // ---- The farm ---------------------------------------------------------------------

    public function index(Request $request)
    {
        $k = $this->at->farm->weather_key;
        $here = $k ? array_map('floatval', explode(',', $k)) : null;
        $kind = isset(Expert::KINDS[$request->query('kind')]) ? $request->query('kind') : null;
        $list = Expert::where('status', 'on')->when($kind, fn ($q) => $q->where('kind', $kind))->get()->each(fn ($e) => $e->far = Market::km($here, $e->latitude, $e->longitude))
            ->filter(fn ($e) => $e->call_price !== null || $e->far === null || $e->far <= $e->km)->sortBy(fn ($e) => $e->far ?? 9999)->take(60);

        return view('together.experts', ['list' => $list, 'kind' => $kind, 'mine' => Booking::with('expert')->latest('id')->limit(20)->get(), 'may' => $this->at->allows('production')]);
    }

    public function show(Request $request, int $id)
    {
        $e = Expert::where('status', 'on')->findOrFail($id);

        return view('together.expert', ['e' => $e, 'may' => $this->at->allows('production'), 'phone' => $this->at->farm->market['phone'] ?? $request->user()->phone, 'scans' => Diagnosis::where('status', 'done')->latest('id')->limit(15)->get(), 'said' => Booking::withoutGlobalScope('farm')->where('expert_id', $e->id)->whereNotNull('review')->latest('id')->limit(8)->get()]);
    }

    public function book(Request $request, int $id)
    {
        abort_unless($this->at->allows('production'), 403);
        $e = Expert::where('status', 'on')->findOrFail($id);
        abort_if($e->user_id === $request->user()->id, 422, 'You cannot book yourself.');
        $ways = array_keys(array_filter(['visit' => $e->visit_price !== null, 'call' => $e->call_price !== null]));
        $d = $request->validate(['way' => ['required', Rule::in($ways)], 'about' => 'required|string|max:2000', 'day' => 'required|date|after_or_equal:today|before:+4 months', 'time' => 'required|date_format:H:i', 'phone' => ['required', 'string', 'max:40', 'regex:/\d{3}.*\d{3}/'], 'diagnosis_id' => ['nullable', CurrentFarm::owns(Diagnosis::class)]]);
        $b = Booking::create(['user_id' => $request->user()->id, 'expert_id' => $e->id, 'way' => $d['way'], 'about' => $d['about'], 'diagnosis_id' => $d['diagnosis_id'] ?? null, 'at' => "{$d['day']} {$d['time']}", 'price' => $e->{$d['way'].'_price'}, 'phone' => $d['phone'], 'share' => $request->boolean('share'), 'status' => 'asked']);
        Notify::send([$e->user_id], 'people', "{$this->at->farm->name} asks for a ".($b->way === 'visit' ? 'visit' : 'call'), $b->at->format('l j F, H:i').'. '.$b->about, "/buyer/expert/{$b->id}", null, true);

        return redirect("/admin/bookings/{$b->id}")->with('ok', "Asked. We tell you when {$e->name} answers. In an emergency, phone a vet now.");
    }

    public function booking(int $id)
    {
        return view('together.booking', ['b' => $b = Booking::with(['expert', 'notes.user', 'diagnosis'])->findOrFail($id), 'desk' => false, 'layout' => 'layouts.admin', 'base' => "/admin/bookings/{$b->id}"]);
    }

    public function act(Request $request, int $id, string $do)
    {
        abort_unless($this->at->allows('production'), 403);
        $b = Booking::with('expert')->findOrFail($id);
        $tell = fn (string $t, ?string $body = null) => Notify::send([$b->expert->user_id], 'people', $t, $body, "/buyer/expert/{$b->id}");
        switch ($do) {
            case 'off':
                abort_unless(in_array($b->status, ['asked', 'agreed'], true), 404);
                $b->update(['status' => 'off', 'share' => false]);
                $tell("{$this->at->farm->name} cancelled", $b->at->format('l j F, H:i'));

                return back()->with('ok', 'Cancelled.');
            case 'share':
                abort_unless(in_array($b->status, ['asked', 'agreed'], true), 404);
                $b->update(['share' => ! $b->share]);

                return back()->with('ok', $b->share ? 'The expert can look at your records while this booking is open.' : 'Your records are closed again.');
            case 'note':
                return $this->note($request, $b, $tell, $this->at->farm->name);
            case 'stars':
                abort_unless($b->status === 'done' && ! $b->stars, 404);
                $b->update($request->validate(['stars' => 'required|integer|between:1,5', 'review' => 'nullable|string|max:500']));

                return back()->with('ok', 'Thank you.');
        }
        abort(404);
    }

    private function note(Request $request, Booking $b, \Closure $tell, string $who)
    {
        abort_unless(in_array($b->status, ['asked', 'agreed', 'done'], true), 404);
        $d = $request->validate(['body' => 'required|string|max:1000']);
        BookingNote::create(['booking_id' => $b->id, 'user_id' => $request->user()->id, 'body' => $d['body']]);
        $tell("{$who} wrote to you", $d['body']);

        return back();
    }

    // ---- The expert's desk ---------------------------------------------------------------

    private function me(Request $r): ?Expert
    {
        return Expert::where('user_id', $r->user()->id)->first();
    }

    private function job(Request $r, int $id): Booking
    {
        return Booking::withoutGlobalScope('farm')->with(['farm', 'notes.user', 'user', 'expert'])->where('expert_id', $this->me($r)?->id ?? 0)->findOrFail($id);
    }

    public function desk(Request $request)
    {
        $e = $this->me($request);

        return view('together.desk', ['e' => $e, 'list' => $e ? Booking::withoutGlobalScope('farm')->with('farm')->where('expert_id', $e->id)->orderByRaw("CASE status WHEN 'asked' THEN 0 WHEN 'agreed' THEN 1 ELSE 2 END")->orderByDesc('at')->paginate(30) : null]);
    }

    public function saveDesk(Request $request)
    {
        $e = $this->me($request);
        abort_if($e?->status === 'off', 403, 'Your expert page was closed. Write to us with Contact us.');
        $d = $request->validate(['kind' => ['required', Rule::in(array_keys(Expert::KINDS))], 'name' => 'required|string|max:120', 'licence' => 'required_if:kind,vet|nullable|string|max:80', 'about' => 'required|string|max:2000', 'skills' => 'nullable|string|max:300', 'languages' => 'nullable|string|max:120', 'phone' => ['required', 'string', 'max:40', 'regex:/\d{3}.*\d{3}/'], 'place' => 'required|string|max:160', 'km' => 'required|integer|between:5,1000', 'visit_price' => 'nullable|numeric|min:0|required_without:call_price', 'call_price' => 'nullable|numeric|min:0', 'pay' => 'nullable|string|max:500'], ['licence.required_if' => 'A vet needs a registration number. We check it.', 'visit_price.required_without' => 'Give a price for a visit or for a call.']);
        $p = Place::point($d['place']);
        [$lat, $lon] = $p ? explode(',', $p['key']) : [null, null];
        // Who someone is was checked by us, so changing it is checked again.
        $again = ! $e || $e->status === 'asked' || $e->kind !== $d['kind'] || $e->name !== $d['name'] || $e->licence !== ($d['licence'] ?? null);
        $e = Expert::updateOrCreate(['user_id' => $request->user()->id], $d + ['latitude' => $lat, 'longitude' => $lon, 'status' => $again ? 'asked' : ($request->boolean('away') ? 'away' : 'on')]);
        if ($again) {
            Notify::team("Expert to check: {$e->name}", Expert::KINDS[$e->kind].($e->licence ? ", {$e->licence}" : ''), '/platform/together');
        }

        return back()->with('ok', $again ? 'Thank you. We check your details and tell you when farms can book you.' : 'Saved.');
    }

    public function one(Request $request, int $id)
    {
        $b = $this->job($request, $id);
        $see = ! $b->shared() ? null : Hq::as($b->farm, fn () => [
            'cycles' => Cycle::where('status', 'active')->get()->map(fn ($c) => ['name' => $c->name, 'kind' => $c->definition()['name'] ?? $c->enterprise, 'age' => $c->age(), 'quantity' => $c->quantity, 'size' => $c->quantity ? number_format($c->alive()) : ($c->hectares ? qty($c->hectares).' ha' : ''), 'started' => $c->started_on, 'deaths' => (int) DailyRecord::where('cycle_id', $c->id)->whereDate('date', '>', today()->subDays(14))->sum('deaths')]),
            'treatments' => Treatment::with('cycle')->whereDate('date', '>', today()->subDays(120))->latest('date')->limit(40)->get()->map(fn ($t) => ['on' => $t->date, 'what' => $t->product, 'kind' => $t->kind, 'batch' => $t->cycle?->name, 'dose' => $t->dose]),
            'scan' => $b->diagnosis_id ? Diagnosis::find($b->diagnosis_id) : null,
        ]);

        return view('together.booking', ['b' => $b, 'desk' => true, 'see' => $see, 'layout' => 'layouts.buyer', 'base' => "/buyer/expert/{$b->id}"]);
    }

    public function photo(Request $request, int $id, int $n)
    {
        $b = $this->job($request, $id);
        abort_unless($b->shared() && $b->diagnosis_id, 404);
        $d = Diagnosis::withoutGlobalScope('farm')->where('farm_id', $b->farm_id)->findOrFail($b->diagnosis_id);

        return Shelf::show($d->images[$n] ?? abort(404), cache: 'private, no-store');
    }

    public function answer(Request $request, int $id, string $do)
    {
        $b = $this->job($request, $id);
        $e = $b->expert;
        $tell = fn (string $t, ?string $body = null, bool $now = false) => Notify::farm($b->farm, 'production', 'people', $t, $body, "/admin/bookings/{$b->id}", $now);
        switch ($do) {
            case 'agree':
                $d = $request->validate(['day' => 'required|date|after_or_equal:today', 'time' => 'required|date_format:H:i', 'price' => 'nullable|numeric|min:0']);
                if (! in_array($b->status, ['asked', 'agreed'], true)) {
                    throw ValidationException::withMessages(['day' => 'This booking is closed.']);
                }
                $b->update(['status' => 'agreed', 'at' => "{$d['day']} {$d['time']}", 'price' => $d['price'] ?? $b->price]);
                $tell("{$e->name} agreed", $b->at->format('l j F, H:i').($b->price ? ', '.money($b->price) : '').". Phone: {$e->phone}", true);

                return back()->with('ok', 'The farm knows now.');
            case 'decline':
                abort_unless($b->status === 'asked', 404);
                $b->update(['status' => 'declined', 'share' => false]);
                $tell("{$e->name} cannot come", 'Please ask someone else.', true);

                return back();
            case 'note':
                return $this->note($request, $b, $tell, $e->name);
            case 'done':
                abort_unless($b->status === 'agreed', 404);
                $d = $request->validate(['report' => 'required|string|max:8000', 'again_on' => 'nullable|date|after:today']);
                $b->update($d + ['status' => 'done', 'share' => false]);
                if (! empty($d['again_on'])) {
                    Hq::as($b->farm, fn () => Task::create(['title' => "Follow-up with {$e->name}", 'instructions' => 'Asked for in the report of '.$b->at->format('j F').'.', 'due_on' => $d['again_on']]));
                }
                $tell("{$e->name} wrote the report", 'Read what to do next.');

                return back()->with('ok', 'Sent to the farm.');
        }
        abort(404);
    }
}
