<?php

namespace App\Http\Controllers;

use App\Models\Pool;
use App\Models\PoolJoin;
use App\Models\PoolNote;
use App\Services\Market;
use App\Services\Notify;
use App\Support\Access;
use App\Support\CurrentFarm;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Buying together, and sharing a trip. Money goes between the farms: we never hold it. */
class PoolController extends Controller
{
    public function __construct(private CurrentFarm $at) {}

    private function kind(Request $r): string
    {
        return $r->is('*trips*') ? 'trip' : 'buy';
    }

    private function base(string $kind): string
    {
        return $kind === 'buy' ? '/admin/group-buying' : '/admin/trips';
    }

    private function here(): ?array
    {
        $k = $this->at->farm->weather_key;

        return $k ? array_map('floatval', explode(',', $k)) : null;
    }

    public function index(Request $request)
    {
        $kind = $this->kind($request);
        $here = $this->here();
        $id = $this->at->id();
        $q = trim((string) $request->query('q'));
        $like = '%'.addcslashes($q, '%_\\').'%';
        $all = Pool::with(['joins', 'farm'])->where('kind', $kind)->where('status', 'open')->where('farm_id', '!=', $id)->whereDoesntHave('joins', fn ($j) => $j->where('farm_id', $id))->whereDate('closes_on', '>=', today())->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('title', 'like', $like)->orWhere('place', 'like', $like)->orWhere('to_place', 'like', $like)))->latest('id')->limit(300)->get()
            ->each(fn ($p) => $p->far = Market::km($here, $p->latitude, $p->longitude))->sortBy(fn ($p) => $p->far ?? 9999)->take(60);

        return view('together.pools', ['kind' => $kind, 'base' => $this->base($kind), 'list' => $all, 'q' => $q, 'may' => $this->at->allows('stock'),
            'mine' => Pool::with('joins')->where('kind', $kind)->where(fn ($w) => $w->where('farm_id', $id)->orWhereHas('joins', fn ($j) => $j->where('farm_id', $id)))->latest('id')->limit(20)->get()]);
    }

    public function create(Request $request)
    {
        $kind = $this->kind($request);

        return view('together.pool-form', ['kind' => $kind, 'base' => $this->base($kind), 'phone' => $this->at->farm->market['phone'] ?? $request->user()->phone, 'pay' => $this->at->farm->market['pay'] ?? null, 'farm' => $this->at->farm]);
    }

    public function store(Request $request)
    {
        $kind = $this->kind($request);
        $d = $request->validate([
            'title' => 'required|string|max:120', 'about' => 'nullable|string|max:2000', 'unit' => 'required|string|max:20', 'goal' => 'required|numeric|gt:0|max:1000000', 'own' => 'nullable|numeric|min:0|lte:goal',
            'place' => 'required|string|max:160', 'closes_on' => 'required|date|after_or_equal:today|before:+6 months', 'on_day' => 'required|date|after_or_equal:closes_on|before:+8 months', 'phone' => ['required', 'string', 'max:40', 'regex:/\d{3}.*\d{3}/'], 'pay' => 'nullable|string|max:500',
        ] + ($kind === 'buy' ? ['price' => 'required|numeric|gt:0', 'alone' => 'nullable|numeric|gt:0'] : ['to_place' => 'required|string|max:160', 'cost' => 'required|numeric|gt:0']), ['on_day.after_or_equal' => 'The day must be on or after the last day to join.', 'own.lte' => 'Your part is bigger than the whole.']);
        app(Access::class)->need('pools');
        [$lat, $lon] = $this->here() ?? [null, null];
        $p = Pool::create(['own' => $d['own'] ?? 0] + $d + ['kind' => $kind, 'farm_id' => $this->at->id(), 'user_id' => $request->user()->id, 'latitude' => $lat, 'longitude' => $lon, 'status' => 'open']);

        return redirect($p->path())->with('ok', $kind === 'buy' ? 'Started. Farms near you can join now.' : 'Your trip is shown. Farms near you can load with you.');
    }

    private function find(Request $request, int $id): Pool
    {
        return Pool::with(['joins.farm', 'joins.user', 'farm', 'notes.user'])->where('kind', $this->kind($request))->findOrFail($id);
    }

    public function show(Request $request, int $id)
    {
        $p = $this->find($request, $id);
        $own = $p->farm_id === $this->at->id();
        $me = $p->part($this->at->id());
        abort_unless($own || $me || $p->status === 'open', 404);

        return view('together.pool', ['p' => $p, 'own' => $own, 'me' => $me, 'base' => $this->base($p->kind), 'may' => $this->at->allows('stock'), 'far' => Market::km($this->here(), $p->latitude, $p->longitude), 'phone' => $this->at->farm->market['phone'] ?? $request->user()->phone]);
    }

    private function tell(Pool $p, string $title, ?string $body, ?int $except): void
    {
        foreach ([$p->farm, ...$p->joins()->with('farm')->get()->pluck('farm')] as $f) {
            if ($f && $f->id !== $except) {
                Notify::farm($f, 'stock', 'people', $title, $body, $p->path());
            }
        }
    }

    public function act(Request $request, int $id, string $do)
    {
        abort_unless($this->at->allows('stock'), 403, 'Ask the owner or manager of your farm to do this.');
        $p = $this->find($request, $id);
        $farm = $this->at->farm;
        $own = $p->farm_id === $farm->id;
        $me = $p->part($farm->id);
        $no = fn (string $s) => throw ValidationException::withMessages(['pool' => $s]);
        switch ($do) {
            case 'join':
                abort_if($own, 404);
                $d = $request->validate(['quantity' => 'required|numeric|gt:0|max:1000000', 'note' => 'nullable|string|max:300', 'phone' => ['required', 'string', 'max:40', 'regex:/\d{3}.*\d{3}/']]);
                DB::transaction(function () use ($p, $d, $farm, $request, $no) {
                    $p = Pool::with('joins')->lockForUpdate()->findOrFail($p->id);
                    if ($p->status !== 'open' || $p->closes_on->lt(today())) {
                        $no('This is closed for new parts.');
                    }
                    $others = $p->own + $p->joins->where('farm_id', '!=', $farm->id)->sum('quantity');
                    if ($p->kind === 'trip' && $others + $d['quantity'] > $p->goal) {
                        $no('Only '.units(max(0, $p->goal - $others), $p->unit).' still fits.');
                    }
                    PoolJoin::updateOrCreate(['pool_id' => $p->id, 'farm_id' => $farm->id], $d + ['user_id' => $request->user()->id]);
                });
                Notify::farm($p->farm, 'stock', 'people', "{$farm->name} joined: {$p->title}", units($d['quantity'], $p->unit), $p->path());
                $p->load('joins');
                if ($p->kind === 'buy' && $p->taken() >= $p->goal && $p->taken() - $d['quantity'] < $p->goal) {
                    $this->tell($p, "Enough farms joined: {$p->title}", 'The better price is reached. The farm that started it can order now.', null);
                }

                return back()->with('ok', 'You are in. You now see how to reach and pay the farm that started it.');
            case 'leave':
                abort_unless($me, 404);
                if ($p->status !== 'open') {
                    $no('It is fixed already. Phone the farm that started it.');
                }
                $me->delete();
                Notify::farm($p->farm, 'stock', 'people', "{$farm->name} left: {$p->title}", null, $p->path());

                return redirect($this->base($p->kind))->with('ok', 'You are out.');
            case 'note':
                abort_unless($own || $me, 404);
                $d = $request->validate(['body' => 'required|string|max:1000']);
                PoolNote::create(['pool_id' => $p->id, 'user_id' => $request->user()->id, 'body' => $d['body']]);
                $this->tell($p, "{$farm->name} wrote about: {$p->title}", $d['body'], $farm->id);

                return back();
            case 'report':
                $d = $request->validate(['why' => 'required|string|max:300']);
                Notify::team("Reported: {$p->title}", "{$farm->name}: {$d['why']}", '/platform/together');

                return back()->with('ok', 'Thank you. Our team will look at it.');
            case 'paid':
                abort_unless($own, 404);
                $j = $p->joins->firstWhere('id', $request->integer('join')) ?? abort(404);
                $j->update(['paid' => ! $j->paid]);
                if ($j->paid) {
                    Notify::farm($j->farm, 'stock', 'people', "Your payment arrived: {$p->title}", null, $p->path());
                }

                return back();
            case 'set': case 'done': case 'off':
                abort_unless($own, 404);
                $from = ['set' => ['open'], 'done' => ['set'], 'off' => ['open', 'set']][$do];
                if (! in_array($p->status, $from, true)) {
                    $no('This was changed already.');
                }
                $p->update(['status' => $do]);
                $this->tell($p, ['set' => ($p->kind === 'buy' ? 'The order is placed' : 'The trip is fixed').": {$p->title}", 'done' => "Finished: {$p->title}", 'off' => "Called off: {$p->title}"][$do], $do === 'set' ? 'On '.$p->on_day->format('l j F').', '.$p->place.'.' : null, $farm->id);

                return back()->with('ok', ['set' => 'Everyone knows now.', 'done' => 'Well done.', 'off' => 'Called off. Everyone was told.'][$do]);
        }
        abort(404);
    }
}
