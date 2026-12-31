<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Animal;
use App\Models\Cycle;
use App\Models\Item;
use App\Models\Listing;
use App\Models\MarketChat;
use App\Models\MarketOrder;
use App\Models\MarketReview;
use App\Models\MarketWant;
use App\Services\Market;
use App\Services\Notify;
use App\Support\Access;
use App\Support\CurrentFarm;
use App\Support\Shelf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** The market as a farm sees it: what it sells, who asks, and what it is paid. */
class SellController extends Controller
{
    public function __construct(private Market $market, private CurrentFarm $at) {}

    public function index(Request $request)
    {
        $mine = Listing::withCount(['orders as waiting' => fn ($q) => $q->where('status', 'asked')->where('turn', 'farm')])->latest('id')->paginate(24);
        $sums = MarketOrder::where('status', 'done')->where('done_at', '>', now()->subDays(90))->get();

        return view('sell.index', ['list' => $mine, 'name' => Market::name($this->at->id()), 'waiting' => MarketOrder::where('status', 'asked')->where('turn', 'farm')->count(), 'open' => MarketOrder::whereIn('status', ['accepted', 'ready'])->count(), 'sum' => $sums->sum(fn ($o) => $o->total()), 'chats' => MarketChat::where('new_farm', true)->count(), 'set' => $this->at->farm->market ?? [], 'wants' => $this->wants()->count()]);
    }

    private function wants()
    {
        $grow = Cycle::where('status', 'active')->pluck('enterprise')->all();
        $cats = collect(config('market.items'))->filter(fn ($i) => array_intersect($i['from'], $grow))->keys()->merge(Listing::pluck('category'))->unique();

        return MarketWant::open()->with('user')->whereIn('category', $cats)->whereNotIn('user_id', $this->at->farm->users()->pluck('users.id'))->latest('id')->limit(100)->get();
    }

    private function form(Listing $l)
    {
        return view('sell.form', ['l' => $l, 'cycles' => Cycle::where('status', 'active')->orWhere('id', $l->cycle_id)->orderByDesc('id')->get(), 'items' => app(Access::class)->has('stock') ? Item::where('on_hand', '>', 0)->orWhere('id', $l->item_id)->orderBy('name')->get() : collect(), 'animals' => Animal::where('status', 'active')->when($l->cycle_id, fn ($q) => $q->where('cycle_id', $l->cycle_id))->orderBy('tag')->limit(300)->get(), 'set' => $this->at->farm->market ?? [], 'stop' => $l->exists ? $this->market->stop($l) : null, 'proof' => $l->exists ? $this->market->proof((clone $l)->forceFill(['proof' => true])) : []]);
    }

    public function create(Request $request)
    {
        $set = $this->at->farm->market ?? [];
        $c = $request->integer('cycle') ? Cycle::find($request->integer('cycle')) : null;
        $cat = $c ? collect(config('market.items'))->search(fn ($i) => in_array($c->enterprise, $i['from'], true)) : null;
        $l = new Listing(['cycle_id' => $c?->id, 'category' => $cat ?: null, 'title' => $c?->name, 'quantity' => $c && ($c->definition()['engine'] ?? '') !== 'crop' ? $c->alive() : null, 'offers' => true, 'pickup' => true, 'proof' => (bool) $c, 'delivery' => $set['delivery'] ?? false, 'delivery_fee' => $set['fee'] ?? 0, 'delivery_area' => $set['area'] ?? null, 'minimum' => 1, 'place' => $this->at->farm->region]);

        return $this->form($l);
    }

    public function edit(int $id)
    {
        return $this->form(Listing::findOrFail($id));
    }

    public function save(Request $request, ?int $id = null)
    {
        $l = $id ? Listing::findOrFail($id) : new Listing;
        $d = $request->validate([
            'category' => ['required', Rule::in(array_keys(config('market.items')))], 'title' => 'required|string|max:120', 'body' => 'nullable|string|max:3000', 'unit' => 'required|string|max:20', 'price' => 'required|numeric|between:0.01,9999999', 'quantity' => 'required|numeric|between:0,9999999', 'minimum' => 'nullable|numeric|between:0.01,9999999',
            'ready_on' => 'nullable|date|before:+2 years', 'ends_on' => 'nullable|date|after_or_equal:today|before:+2 years', 'deposit' => 'nullable|integer|between:0,100', 'delivery_fee' => 'nullable|numeric|between:0,100000', 'delivery_area' => 'nullable|string|max:200', 'place' => 'nullable|string|max:120',
            'cycle_id' => ['nullable', CurrentFarm::owns(Cycle::class)], 'item_id' => ['nullable', CurrentFarm::owns(Item::class)], 'animals' => 'nullable|array|max:200', 'animals.*' => ['integer', CurrentFarm::owns(Animal::class)],
            'photos' => 'nullable|array|max:6', 'photos.*' => Shelf::RULE, 'drop' => 'nullable|array', 'drop.*' => 'integer',
        ]);
        foreach (['offers', 'pickup', 'delivery', 'proof'] as $k) {
            $d[$k] = $request->boolean($k);
        }
        if (! $d['pickup'] && ! $d['delivery']) {
            throw ValidationException::withMessages(['pickup' => 'Choose how the buyer gets it.']);
        }
        $old = $l->photos ?? [];
        $gone = array_values(array_intersect_key($old, array_flip($d['drop'] ?? [])));
        $keep = array_values(array_diff($old, $gone));
        $new = $request->file('photos') ?? [];
        if (count($keep) + count($new) > 6) {
            throw ValidationException::withMessages(['photos' => 'Six photos at most.']);
        }
        if ($new) {
            app(Access::class)->need('storage_mb', .3);
        }
        unset($d['drop'], $d['photos']);
        $d = ['minimum' => $d['minimum'] ?? 1, 'deposit' => $d['deposit'] ?? 0, 'delivery_fee' => $d['delivery_fee'] ?? 0, 'animals' => isset($d['animals']) ? array_map('intval', $d['animals']) : null] + $d;
        $l->fill($d);
        $l->photos = [...$keep, ...array_map(fn ($f) => Shelf::photo($f, 'market'), array_values($new))];
        $l->user_id ??= $request->user()->id;
        // Someone who sold out and typed a new amount wants to sell again.
        $again = $l->status === 'sold' && $l->quantity > 0;
        $l->save();
        Shelf::delete($gone);
        if ($request->input('go') === 'live' || $again || $l->status === 'live') {
            try {
                $this->market->publish($l);
            } catch (ValidationException $e) {
                // What was typed is kept, but not shown to buyers.
                $l->status === 'live' && $l->update(['status' => 'paused']);

                return redirect("/admin/market/{$l->id}")->with('ok', 'Saved, but not shown to buyers yet.')->withErrors($e->errors());
            }

            return redirect('/admin/market')->with('ok', "{$l->title} is for sale. Buyers can see it now.");
        }

        return redirect("/admin/market/{$l->id}")->with('ok', 'Saved. Only you can see it until you put it up for sale.');
    }

    public function state(Request $request, int $id, string $do)
    {
        $l = Listing::findOrFail($id);
        if ($do === 'live') {
            $this->market->publish($l);

            return back()->with('ok', 'For sale. Buyers can see it now.');
        }
        if ($do === 'pause') {
            $l->status === 'live' && $l->update(['status' => 'paused']);

            return back()->with('ok', 'Paused. Buyers no longer see it.');
        }
        if ($l->orders()->exists()) {
            $l->update(['status' => 'ended']);

            return redirect('/admin/market')->with('ok', 'Ended. It stays in your history because people ordered it.');
        }
        $l->delete();

        return redirect('/admin/market')->with('ok', 'Deleted.');
    }

    public function settings(Request $request)
    {
        $farm = $this->at->farm;
        if ($request->isMethod('post')) {
            $d = $request->validate(['phone' => ['required', 'string', 'max:40', 'regex:/\d{3}.*\d{3}/'], 'pay' => 'required|string|max:1000', 'about' => 'nullable|string|max:1000', 'fee' => 'nullable|numeric|between:0,100000', 'area' => 'nullable|string|max:200'], ['phone.regex' => 'Type a phone number that buyers can call.']);
            $farm->update(['market' => $d + ['delivery' => $request->boolean('delivery')]]);

            return redirect('/admin/market')->with('ok', 'Saved.');
        }

        return view('sell.settings', ['set' => $farm->market ?? [], 'farm' => $farm]);
    }

    public function orders(Request $request)
    {
        $tabs = ['new' => ['asked'], 'open' => ['accepted', 'ready', 'handed'], 'old' => ['done', 'refused', 'cancelled', 'expired']];
        $tab = isset($tabs[$request->query('show')]) ? $request->query('show') : 'new';

        return view('sell.orders', ['tab' => $tab, 'counts' => array_map(fn ($s) => MarketOrder::whereIn('status', $s)->count(), $tabs), 'list' => MarketOrder::with(['listing', 'buyer'])->whereIn('status', $tabs[$tab])->latest('updated_at')->paginate(30)->withQueryString()]);
    }

    public function order(int $id)
    {
        $o = MarketOrder::with(['listing.cycle', 'buyer', 'reviews', 'invoice'])->findOrFail($id);
        $can = app(Access::class);

        return view('market.order', ['o' => $o, 'l' => $o->listing, 'side' => 'farm', 'wait' => $this->market->wait($o->listing), 'chat' => MarketChat::where('listing_id', $o->listing_id)->where('buyer_id', $o->buyer_id)->first(), 'stars' => MarketReview::where('buyer_id', $o->buyer_id)->where('of_farm', false)->avg('stars'), 'bought' => MarketOrder::withoutGlobalScope('farm')->where('buyer_id', $o->buyer_id)->where('status', 'done')->count(), 'kind' => \App\Models\Buyer::find($o->buyer_id),
            'books' => $can->has('market.books') && $can->has('sales') && $this->at->allows('finance') ? Account::where('group', 'cash')->orderBy('code')->get() : null]);
    }

    public function act(Request $request, int $id, string $do)
    {
        $o = MarketOrder::findOrFail($id);
        if ($do === 'review') {
            $d = $request->validate(['stars' => 'required|integer|between:1,5', 'body' => 'nullable|string|max:600']);
            $this->market->review($o, false, (int) $d['stars'], $d['body'] ?? null);

            return back()->with('ok', 'Saved. Other farms see how this buyer did.');
        }
        if ($do === 'answer') {
            $o->reviews()->where('of_farm', true)->firstOrFail()->update(['answer' => $request->validate(['answer' => 'required|string|max:600'])['answer']]);

            return back()->with('ok', 'Your answer is shown under the rating.');
        }
        if ($do === 'book') {
            app(Access::class)->feature('market.books');
            app(Access::class)->feature('sales');
            abort_unless($this->at->allows('finance'), 403);
            $d = $request->validate(['cash_id' => ['nullable', Rule::exists('accounts', 'id')->where('farm_id', $this->at->id())->where('group', 'cash')]]);
            $i = $this->market->book($o, isset($d['cash_id']) ? (int) $d['cash_id'] : null);

            return back()->with('ok', "Written in your books as invoice {$i->number}.");
        }
        $this->market->act($o, 'farm', $do, $request->validate(MarketController::actRules($do)));

        return back()->with('ok', 'Done. The buyer has been told.');
    }

    public function chats()
    {
        return view('market.chats', ['list' => MarketChat::with(['listing', 'buyer', 'messages' => fn ($q) => $q->latest('id')->limit(1)])->latest('updated_at')->paginate(30), 'base' => '/admin/market/chats', 'side' => 'farm', 'layout' => 'layouts.admin']);
    }

    public function chat(Request $request, int $id)
    {
        $c = MarketChat::with(['listing', 'buyer', 'messages.user'])->findOrFail($id);
        if ($request->isMethod('post')) {
            if ($request->input('do') === 'close') {
                $c->update(['blocked' => ! $c->blocked]);

                return back()->with('ok', $c->blocked ? 'Closed. This person can no longer write to you about this.' : 'Open again.');
            }
            $this->market->say($c, $request->user(), true, $request->validate(['body' => 'required|string|max:2000'])['body']);

            return back();
        }
        $c->new_farm && $c->forceFill(['new_farm' => false])->saveQuietly();

        return view('market.chat', ['c' => $c, 'side' => 'farm', 'layout' => 'layouts.admin', 'base' => '/admin/market/chats']);
    }

    public function wanted()
    {
        return view('sell.wanted', ['list' => $this->wants(), 'mine' => Listing::where('status', 'live')->get(), 'sent' => DB::table('market_answers')->whereIn('listing_id', Listing::pluck('id'))->pluck('market_want_id')->flip()->all()]);
    }

    public function answerWant(Request $request, int $id)
    {
        $w = MarketWant::open()->findOrFail($id);
        $l = Listing::where('status', 'live')->findOrFail($request->validate(['listing' => 'required|integer'])['listing']);
        if (DB::table('market_answers')->insertOrIgnore(['market_want_id' => $w->id, 'listing_id' => $l->id, 'created_at' => now()])) {
            Notify::send([$w->user_id], 'market', $this->at->farm->name." has: {$l->title}", money($l->price)." a {$l->unit}. You asked for \"{$w->title}\".", $l->path());
        }

        return back()->with('ok', 'The buyer has been told, with a link to what you sell.');
    }
}
