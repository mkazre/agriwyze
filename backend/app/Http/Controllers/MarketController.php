<?php

namespace App\Http\Controllers;

use App\Models\Buyer;
use App\Models\Farm;
use App\Models\Listing;
use App\Models\MarketChat;
use App\Models\MarketOrder;
use App\Models\MarketReport;
use App\Models\MarketReview;
use App\Models\MarketWant;
use App\Models\User;
use App\Services\Confirm;
use App\Services\FarmSetup;
use App\Services\Market;
use App\Services\Notify;
use App\Support\Place;
use App\Support\Shelf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** The market as buyers see it. Anyone may look. Farmers can buy too, with the account they have. */
class MarketController extends Controller
{
    public function __construct(private Market $market) {}

    // ---- For everyone ---------------------------------------------------------------
    public function index(Request $request)
    {
        $f = Market::filter($request->query());
        $at = Market::at($request->user());
        $list = $this->market->browse($f, $at)->paginate(24)->withQueryString();

        return view('market.index', ['f' => $f, 'list' => $list, 'at' => $at, 'saved' => $this->saved($request), 'counts' => Listing::open()->selectRaw('category, COUNT(*) AS n')->groupBy('category')->pluck('n', 'category')]);
    }

    private function saved(Request $r): array
    {
        return $r->user() ? DB::table('market_saves')->where('user_id', $r->user()->id)->pluck('listing_id')->flip()->all() : [];
    }

    private function find(string $one): Listing
    {
        return Listing::withoutGlobalScope('farm')->with(['farm', 'cycle'])->findOrFail((int) $one);
    }

    public function show(Request $request, string $one)
    {
        $l = $this->find($one);
        $u = $request->user();
        $own = $u && $u->farms()->whereKey($l->farm_id)->exists();
        $open = Listing::open()->whereKey($l->id)->exists();
        $mine = $u ? MarketOrder::of($u)->where('listing_id', $l->id)->whereIn('status', MarketOrder::OPEN)->latest('id')->first() : null;
        abort_unless($open || $own || $mine, 404, 'This is no longer for sale.');
        if ($open && ! $own) {
            Listing::withoutGlobalScope('farm')->whereKey($l->id)->toBase()->increment('views');
        }
        $at = Market::at($u);

        return view('market.show', [
            'l' => $l, 'own' => $own, 'open' => $open, 'mine' => $mine, 'km' => Market::km($at, $l->latitude, $l->longitude), 'proof' => $this->market->proof($l), 'wait' => $this->market->wait($l), 'name' => Market::name($l->farm_id),
            'reviews' => MarketReview::with('buyer')->where('farm_id', $l->farm_id)->where('of_farm', true)->where('hidden', false)->latest('id')->limit(5)->get(),
            'saved' => isset($this->saved($request)[$l->id]), 'buyer' => $u ? Buyer::find($u->id) : null, 'u' => $u, 'last' => $u ? MarketOrder::of($u)->latest('id')->first() : null,
            'more' => Listing::open()->with('farm')->where('category', $l->category)->whereKeyNot($l->id)->latest('live_at')->limit(4)->get(), 'at' => $at,
        ]);
    }

    public function farm(int $id)
    {
        $farm = Farm::where('kind', 'farm')->findOrFail($id);
        $list = Listing::open()->with('farm')->where('farm_id', $id)->latest('live_at')->paginate(24);
        $reviews = MarketReview::with('buyer')->where('farm_id', $id)->where('of_farm', true)->where('hidden', false)->latest('id')->limit(20)->get();
        abort_if($list->isEmpty() && $reviews->isEmpty(), 404);

        return view('market.farm', ['farm' => $farm, 'list' => $list, 'reviews' => $reviews, 'name' => Market::name($id), 'at' => null, 'saved' => []]);
    }

    public function photo(Request $request, int $id, int $n)
    {
        $l = Listing::withoutGlobalScope('farm')->findOrFail($id);
        $path = $l->photos[$n] ?? abort(404);
        $open = in_array($l->status, ['live', 'sold', 'ended'], true) && ! $l->hidden;
        $u = $request->user();
        abort_unless($open || ($u && ($u->is_super || $u->farms()->whereKey($l->farm_id)->exists() || MarketOrder::of($u)->where('listing_id', $id)->exists())), 404);

        return Shelf::show($path, $open, $request->boolean('s'), $open ? 'public, max-age=86400' : 'private, max-age=3600');
    }

    /** Back to the same thing after signing in. */
    public function signIn(Request $request, string $one)
    {
        $path = $this->find($one)->path();
        $request->session()->put('url.intended', $path);

        return redirect($request->user() ? $path : '/login');
    }

    public function joinForm(Request $request)
    {
        if (preg_match('~^/market/[a-z0-9-]+$~', (string) $request->query('to'))) {
            $request->session()->put('url.intended', $request->query('to'));
        }

        return view('market.join');
    }

    public static function make(array $d): User
    {
        return DB::transaction(function () use ($d) {
            $u = User::create(['name' => $d['name'], 'email' => strtolower($d['email']), 'password' => $d['password']]);
            $u->forceFill(['terms_at' => now()])->save();
            Buyer::create(['user_id' => $u->id] + self::where($d['place'] ?? null) + ['kind' => $d['kind'] ?? 'home']);
            Confirm::send($u);

            return $u;
        });
    }

    public static function rules(): array
    {
        return ['name' => 'required|string|max:120', 'email' => 'required|email|max:190|unique:users,email', 'password' => 'required|string|min:8|max:200', 'place' => 'nullable|string|max:120', 'kind' => ['nullable', Rule::in(array_keys(config('market.buyers')))]];
    }

    private static function where(?string $place): array
    {
        $p = $place ? Place::point($place) : null;
        [$lat, $lon] = $p ? explode(',', $p['key']) : [null, null];

        return ['place' => $place, 'latitude' => $lat, 'longitude' => $lon];
    }

    public function join(Request $request)
    {
        $u = self::make($request->validate(self::rules() + ['terms' => 'accepted'], ['terms.accepted' => 'Tick the box to agree to the terms and the privacy policy.']));
        Auth::login($u);
        $request->session()->regenerate();

        return redirect()->intended('/market')->with('ok', 'Welcome. We sent a link to '.$u->email.'. Open it once, then you can order.');
    }

    // ---- For signed-in buyers --------------------------------------------------------
    public function order(Request $request, int $id)
    {
        $d = $request->validate(['quantity' => 'required|numeric|between:0.01,9999999', 'price' => 'nullable|numeric|between:0.01,9999999', 'way' => 'required|in:pickup,delivery', 'address' => 'nullable|string|max:300', 'name' => 'required|string|max:120', 'phone' => ['required', 'string', 'max:40', 'regex:/\d{3}.*\d{3}/'], 'wanted_on' => 'nullable|date|after_or_equal:today|before:+2 years', 'note' => 'nullable|string|max:1000'], ['phone.regex' => 'Type a phone number the farm can call.']);
        $o = $this->market->order($request->user(), Listing::open()->with('farm.subscription')->findOrFail($id), $d);

        return redirect("/buyer/orders/{$o->id}")->with('ok', 'Sent to the farm. You get a message when they answer.');
    }

    public function save(Request $request, int $id)
    {
        Listing::open()->findOrFail($id);
        $row = ['user_id' => $request->user()->id, 'listing_id' => $id];
        if (! DB::table('market_saves')->where($row)->delete()) {
            DB::table('market_saves')->insert($row + ['created_at' => now()]);

            return back()->with('ok', 'Saved. You find it under Saved.');
        }

        return back()->with('ok', 'Taken off your list.');
    }

    public function report(Request $request, int $id)
    {
        $l = Listing::open()->findOrFail($id);
        MarketReport::updateOrCreate(['user_id' => $request->user()->id, 'listing_id' => $l->id], ['reason' => $request->validate(['reason' => 'required|string|max:600'])['reason'], 'done_at' => null]);
        Notify::team('Reported in the market: '.$l->title, $request->input('reason'), '/platform/market');

        return back()->with('ok', 'Thank you. Our team will look at it.');
    }

    public function orders(Request $request)
    {
        $old = $request->query('show') === 'old';

        return view('market.orders', ['old' => $old, 'list' => MarketOrder::of($request->user())->with(['listing', 'farm'])->when($old, fn ($q) => $q->whereNotIn('status', MarketOrder::OPEN), fn ($q) => $q->whereIn('status', MarketOrder::OPEN))->latest('updated_at')->paginate(20)->withQueryString()]);
    }

    public function one(Request $request, int $id)
    {
        $o = MarketOrder::of($request->user())->with(['listing.cycle', 'farm', 'reviews'])->findOrFail($id);

        return view('market.order', ['o' => $o, 'l' => $o->listing, 'side' => 'buyer', 'wait' => $this->market->wait($o->listing), 'chat' => MarketChat::of($request->user())->where('listing_id', $o->listing_id)->first()]);
    }

    public static function actRules(string $do): array
    {
        return ['offer' => ['price' => 'required|numeric|between:0.01,9999999'], 'paying' => ['paid_ref' => 'nullable|string|max:120'], 'paid' => ['amount' => 'required|numeric|between:0.01,99999999'], 'problem' => ['problem' => 'required|string|max:1000'], 'refuse' => ['reason' => 'nullable|string|max:300'], 'cancel' => ['reason' => 'nullable|string|max:300']][$do] ?? [];
    }

    public function act(Request $request, int $id, string $do)
    {
        $o = MarketOrder::of($request->user())->findOrFail($id);
        if ($do === 'review') {
            $d = $request->validate(['stars' => 'required|integer|between:1,5', 'body' => 'nullable|string|max:600']);
            $this->market->review($o, true, (int) $d['stars'], $d['body'] ?? null);

            return back()->with('ok', 'Thank you. Others can now see it.');
        }
        $this->market->act($o, 'buyer', $do, $request->validate(self::actRules($do)));

        return back()->with('ok', 'Done. The farm has been told.');
    }

    public function savedList(Request $request)
    {
        $u = $request->user();

        return view('market.saved', ['list' => Listing::withoutGlobalScope('farm')->with('farm')->whereIn('id', DB::table('market_saves')->where('user_id', $u->id)->select('listing_id'))->where('status', '!=', 'draft')->latest('id')->get(), 'searches' => DB::table('market_searches')->where('user_id', $u->id)->latest('id')->get()->map(fn ($s) => (object) ['id' => $s->id, 'f' => json_decode($s->filter, true)]), 'at' => Market::at($u), 'wants' => MarketWant::with('answers.farm')->where('user_id', $u->id)->where('status', 'open')->latest('id')->get()]);
    }

    public function keepSearch(Request $request)
    {
        $f = array_diff_key(Market::filter($request->all()), ['sort' => 1]);
        if (! $f) {
            return back()->withErrors(['q' => 'First choose what you look for.']);
        }
        abort_if(DB::table('market_searches')->where('user_id', $request->user()->id)->count() >= 20, 422, 'You can keep 20 searches.');
        DB::table('market_searches')->insert(['user_id' => $request->user()->id, 'filter' => json_encode($f), 'created_at' => now(), 'updated_at' => now()]);

        return back()->with('ok', 'We tell you when something new fits.');
    }

    public function dropSearch(Request $request, int $id)
    {
        DB::table('market_searches')->where('user_id', $request->user()->id)->where('id', $id)->delete();

        return back()->with('ok', 'Search removed.');
    }

    public function want(Request $request)
    {
        $d = $request->validate(['category' => ['required', Rule::in(array_keys(config('market.items')))], 'title' => 'required|string|max:120', 'body' => 'nullable|string|max:1000', 'quantity' => 'required|numeric|between:0.01,9999999', 'unit' => 'required|string|max:20', 'price' => 'nullable|numeric|between:0.01,9999999', 'place' => 'nullable|string|max:120', 'by_on' => 'nullable|date|after_or_equal:today|before:+2 years']);
        $u = $request->user();
        if (! $u->email_verified_at) {
            return back()->withInput()->withErrors(['title' => 'First confirm your email address. We sent you a link.']);
        }
        abort_if(MarketWant::where('user_id', $u->id)->where('status', 'open')->count() >= 10, 422, 'You can have 10 open requests.');
        $w = MarketWant::create($d + ['user_id' => $u->id]);
        // Farms that have it for sale, or are growing it now.
        $from = config("market.items.{$w->category}.from");
        $farms = DB::table('listings')->where('category', $w->category)->where('updated_at', '>', now()->subMonths(4))->pluck('farm_id')
            ->merge(DB::table('cycles')->where('status', 'active')->whereIn('enterprise', $from)->pluck('farm_id'))->unique()->diff($u->farms()->pluck('farms.id'))->take(300);
        foreach (Farm::whereIn('id', $farms)->where('kind', 'farm')->get() as $farm) {
            if (\App\Support\Hq::as($farm, fn () => app(\App\Support\Access::class)->has('market'))) {
                Notify::farm($farm, 'market', 'market', "Wanted: {$w->title}", rtrim(rtrim(number_format($w->quantity, 2, '.', ' '), '0'), '.')." {$w->unit}".($w->place ? ", {$w->place}" : ''), '/admin/market/wanted', false, "want|{$w->id}|{$farm->id}");
            }
        }

        return redirect('/buyer/saved')->with('ok', 'Farms that grow it have been told. Their offers come here.');
    }

    public function dropWant(Request $request, int $id)
    {
        MarketWant::where('user_id', $request->user()->id)->findOrFail($id)->update(['status' => 'closed']);

        return back()->with('ok', 'Closed.');
    }

    public function chats(Request $request)
    {
        return view('market.chats', ['list' => MarketChat::of($request->user())->with(['listing', 'farm', 'messages' => fn ($q) => $q->latest('id')->limit(1)])->latest('updated_at')->paginate(30), 'base' => '/buyer/chats', 'side' => 'buyer', 'layout' => 'layouts.buyer']);
    }

    public function chat(Request $request, int $id)
    {
        $c = MarketChat::of($request->user())->with(['listing', 'farm', 'messages.user'])->findOrFail($id);
        if ($request->isMethod('post')) {
            $this->market->say($c, $request->user(), false, $request->validate(['body' => 'required|string|max:2000'])['body']);

            return back();
        }
        $c->new_buyer && $c->forceFill(['new_buyer' => false])->saveQuietly();

        return view('market.chat', ['c' => $c, 'side' => 'buyer', 'layout' => 'layouts.buyer', 'base' => '/buyer/chats']);
    }

    public function askFarm(Request $request, int $id)
    {
        $body = $request->validate(['body' => 'required|string|max:2000'])['body'];
        $l = Listing::withoutGlobalScope('farm')->with('farm')->findOrFail($id);
        abort_unless(Listing::open()->whereKey($id)->exists() || MarketOrder::of($request->user())->where('listing_id', $id)->exists(), 404);
        $c = $this->market->chat($request->user(), $l);
        $this->market->say($c, $request->user(), false, $body);

        return redirect("/buyer/chats/{$c->id}");
    }

    public function account(Request $request)
    {
        $u = $request->user();

        return view('market.account', ['u' => $u, 'b' => Buyer::firstOrNew(['user_id' => $u->id], ['kind' => 'home']), 'phone' => (bool) $request->attributes->get('phone'), 'reviews' => MarketReview::with('farm')->where('buyer_id', $u->id)->where('of_farm', false)->latest('id')->limit(10)->get(), 'open' => MarketOrder::of($u)->whereIn('status', MarketOrder::OPEN)->count(), 'chats' => MarketChat::of($u)->where('new_buyer', true)->count()]);
    }

    public function saveAccount(Request $request)
    {
        $d = $request->validate(['name' => 'required|string|max:120', 'phone' => 'nullable|string|max:40', 'kind' => ['required', Rule::in(array_keys(config('market.buyers')))], 'business' => 'nullable|string|max:120', 'place' => 'nullable|string|max:120', 'address' => 'nullable|string|max:300']);
        $u = $request->user();
        $u->forceFill(['name' => $d['name'], 'phone' => $d['phone'] ?? null])->save();
        Buyer::updateOrCreate(['user_id' => $u->id], ['kind' => $d['kind'], 'business' => $d['business'] ?? null, 'address' => $d['address'] ?? null] + self::where($d['place'] ?? null));

        return back()->with('ok', 'Saved.');
    }

    /** A buyer who wants to farm keeps the same account. */
    public function openFarm(Request $request, FarmSetup $setup)
    {
        $u = $request->user();
        abort_if($u->farms()->exists(), 422, 'You already have a farm.');
        $farm = $setup->create($u, ['name' => $request->validate(['farm' => 'required|string|max:120'])['farm']]);

        return AuthController::open($request, $u, $farm);
    }
}
