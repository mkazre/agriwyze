<?php

namespace App\Services;

use App\Jobs\NewListing;
use App\Models\Account;
use App\Models\Buyer;
use App\Models\Contact;
use App\Models\Diagnosis;
use App\Models\Farm;
use App\Models\Invoice;
use App\Models\Listing;
use App\Models\MarketChat;
use App\Models\MarketOrder;
use App\Models\MarketReview;
use App\Models\Treatment;
use App\Models\User;
use App\Support\Access;
use App\Support\CurrentFarm;
use App\Support\Hq;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The market between farms and buyers. Money goes straight from the buyer to the farm: we never hold it.
 * An order: asked (each side may change the price) > accepted > ready > handed > done.
 */
class Market
{
    /** Days a farm or buyer has to answer. */
    public const DAYS = 3;

    private function no(string $what, string $box = 'market'): never
    {
        throw ValidationException::withMessages([$box => $what]);
    }

    // ---- Looking --------------------------------------------------------------------
    public static function filter(array $in): array
    {
        return array_filter([
            'q' => Str::limit(trim((string) ($in['q'] ?? '')), 60, ''),
            'group' => isset(config('market.groups')[$in['group'] ?? '']) ? $in['group'] : null,
            'category' => isset(config('market.items')[$in['category'] ?? '']) ? $in['category'] : null,
            'place' => Str::limit(trim((string) ($in['place'] ?? '')), 60, ''),
            'max' => is_numeric($in['max'] ?? null) && $in['max'] > 0 ? round((float) $in['max'], 2) : null,
            'when' => in_array($in['when'] ?? '', ['now', 'ahead'], true) ? $in['when'] : null,
            'bring' => ! empty($in['bring']) ? 1 : null,
            'sort' => in_array($in['sort'] ?? '', ['near', 'cheap'], true) ? $in['sort'] : null,
        ]);
    }

    /** @param ?array{0: float, 1: float} $at where the buyer is */
    public function browse(array $f, ?array $at = null): Builder
    {
        $items = collect(config('market.items'));
        $like = fn (string $s) => '%'.addcslashes($s, '%_\\').'%';
        $q = Listing::open()->with('farm')
            ->when($f['category'] ?? null, fn ($q, $c) => $q->where('category', $c))
            ->when($f['group'] ?? null, fn ($q, $g) => $q->whereIn('category', $items->where('group', $g)->keys()))
            ->when($f['max'] ?? null, fn ($q, $m) => $q->where('price', '<=', $m))
            ->when($f['bring'] ?? null, fn ($q) => $q->where('delivery', true))
            ->when(($f['when'] ?? '') === 'now', fn ($q) => $q->where(fn ($w) => $w->whereNull('ready_on')->orWhereDate('ready_on', '<=', today())))
            ->when(($f['when'] ?? '') === 'ahead', fn ($q) => $q->whereDate('ready_on', '>', today()))
            ->when($f['place'] ?? null, fn ($q, $p) => $q->where(fn ($w) => $w->where('place', 'like', $like($p))->orWhere('delivery_area', 'like', $like($p))))
            ->when($f['q'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w->where('title', 'like', $like($t))->orWhere('body', 'like', $like($t))
                ->orWhereIn('category', $items->filter(fn ($i) => str_contains(strtolower($i['name']), strtolower($t)))->keys())));
        if (($f['sort'] ?? '') === 'cheap') {
            return $q->orderBy('price')->orderByDesc('id');
        }
        if (($f['sort'] ?? '') === 'near' && $at) {
            return $q->whereNotNull('latitude')->orderByRaw('(latitude - ?) * (latitude - ?) + (longitude - ?) * (longitude - ?) * ?', [$at[0], $at[0], $at[1], $at[1], cos(deg2rad($at[0])) ** 2])->orderByDesc('id');
        }

        return $q->orderByDesc('live_at')->orderByDesc('id');
    }

    public static function km(?array $at, ?float $lat, ?float $lon): ?int
    {
        return $at && $lat !== null && $lon !== null ? (int) max(1, round(111.2 * hypot($at[0] - $lat, ($at[1] - $lon) * cos(deg2rad($at[0]))))) : null;
    }

    /** Where this person buys: their own place, or that of the farm they have open. */
    public static function at(?User $u): ?array
    {
        $b = $u ? Buyer::find($u->id) : null;
        if ($b?->latitude !== null) {
            return [$b->latitude, $b->longitude];
        }
        $key = $u ? (app(CurrentFarm::class)->farm ?? $u->farms()->first())?->weather_key : null;

        return $key ? array_map('floatval', explode(',', $key)) : null;
    }

    /** @return array{stars: ?float, n: int, sold: int} */
    public static function name(int $farm): array
    {
        $r = MarketReview::where('farm_id', $farm)->where('of_farm', true)->where('hidden', false)->selectRaw('AVG(stars) AS s, COUNT(*) AS n')->first();

        return ['stars' => $r->n ? round((float) $r->s, 1) : null, 'n' => (int) $r->n, 'sold' => MarketOrder::withoutGlobalScope('farm')->where('farm_id', $farm)->where('status', 'done')->count()];
    }

    /** What the farm's own records say. Only shown when the farm allows it, and never what it earns or how it treats its people. */
    public function proof(Listing $l): array
    {
        if (! $l->proof || ! $l->cycle) {
            return [];
        }

        return Hq::as($l->farm, function () use ($l) {
            if (! app(Access::class)->has('market.proof')) {
                return [];
            }
            $c = $l->cycle;
            $given = Treatment::where('cycle_id', $c->id)->get();
            $days = $c->dailyRecords()->count();
            $out = [['calendar', 'Started', $c->started_on->format('j M Y')]];
            if ($c->breed_variety) {
                $out[] = ['leaf', 'Breed or variety', $c->breed_variety];
            }
            if (($c->definition()['engine'] ?? '') !== 'crop' && $c->quantity) {
                $out[] = ['clock', 'Age', ($d = $c->age()) < 60 ? "$d days" : ($d < 200 ? floor($d / 7).' weeks' : floor($d / 30.4).' months')];
                $out[] = ['check', 'Alive since the start', round($c->alive() / $c->quantity * 100).'%'];
            }
            if ($days) {
                $out[] = ['book', 'Days with a record', (string) $days];
            }
            if ($n = $given->where('kind', 'vaccine')->count()) {
                $out[] = ['drop', 'Vaccines given', (string) $n];
            }
            $out[] = ['lock', 'Medicine waiting time', ($w = $this->wait($l)) ? 'until '.$w->format('j M Y') : 'none running'];

            return $out;
        });
    }

    /** The first day on which this may be eaten, or null when nothing holds it back. */
    public function wait(Listing $l): ?Carbon
    {
        $kind = $l->def()['wait'];
        if (! $kind || (! $l->cycle_id && ! $l->animals)) {
            return null;
        }

        return Hq::as($l->farm, fn () => Treatment::where(fn ($q) => $q
            ->when($l->cycle_id, fn ($w) => $w->where('cycle_id', $l->cycle_id)->when(! $l->animals, fn ($x) => $x->orWhereHas('animal', fn ($a) => $a->where('cycle_id', $l->cycle_id))))
            ->when($l->animals, fn ($w) => $w->orWhereIn('animal_id', $l->animals)))->get()
            ->map(fn ($t) => $t->date->copy()->addDays($kind === 'milk' ? $t->milk_egg_withdrawal_days : $t->withdrawal_days))->filter(fn ($d) => $d->isAfter(today()))->max());
    }

    /** Why it may not be offered now, or null. */
    public function stop(Listing $l): ?string
    {
        $sick = $l->cycle_id ? Hq::as($l->farm, fn () => Diagnosis::where('cycle_id', $l->cycle_id)->where('status', 'done')->where('created_at', '>', now()->subDays(30))->get()->first(fn ($d) => $d->result['notifiable'] ?? false)) : null;
        if ($sick) {
            return 'The Doctor saw signs of a disease that must be reported in this batch on '.$sick->created_at->format('j M').'. Do not move or sell it until a vet has cleared it.';
        }
        $wait = ! empty($l->def()['food']) ? $this->wait($l) : null;
        if ($wait && (! $l->ready_on || $l->ready_on->lt($wait))) {
            return 'Medicine was given. This may be eaten from '.$wait->format('j F Y').'. Set "Ready from" to that day or later.';
        }

        return null;
    }

    // ---- Selling --------------------------------------------------------------------
    public function publish(Listing $l): void
    {
        if ($why = $l->hidden ? 'Our team took this down: '.$l->hidden : $this->stop($l)) {
            $this->no($why, 'ready_on');
        }
        if ($l->quantity <= 0) {
            $this->no('Type how much you have to sell.', 'quantity');
        }
        if (! ($l->farm->market['phone'] ?? null)) {
            $this->no('First fill in how buyers reach and pay you, under "How I sell".', 'market');
        }
        if ($l->status !== 'live') {
            app(Access::class)->need('listings');
        }
        $first = ! $l->live_at;
        [$lat, $lon] = $l->farm->weather_key ? explode(',', $l->farm->weather_key) : [null, null];
        $l->update(['status' => 'live', 'live_at' => $l->live_at ?? now(), 'latitude' => $lat, 'longitude' => $lon, 'place' => $l->place ?: ($l->farm->region ?: null)]);
        if ($first) {
            NewListing::dispatch($l->id)->afterCommit();
        }
    }

    // ---- Ordering -------------------------------------------------------------------
    private function mayBuy(User $u, int $farm): void
    {
        if (! $u->email_verified_at) {
            $this->no('First confirm your email address. We sent you a link.');
        }
        if (Buyer::find($u->id)?->barred_at) {
            $this->no('Your account cannot buy now. Please send us a message on the Contact page.');
        }
        if ($u->farms()->whereKey($farm)->exists()) {
            $this->no('This is your own farm.');
        }
    }

    public function order(User $u, Listing $l, array $d): MarketOrder
    {
        $this->mayBuy($u, $l->farm_id);
        if (! in_array($l->farm->subscription?->state(), ['active', 'trial', 'grace'], true)) {
            $this->no('This farm cannot take orders at the moment.');
        }
        $n = round((float) $d['quantity'], 2);
        if ($n > $l->quantity || $n < min($l->minimum, $l->quantity)) {
            $this->no('Order between '.self::n(min($l->minimum, $l->quantity)).' and '.self::n($l->quantity).'.', 'quantity');
        }
        $price = $l->offers && ! empty($d['price']) ? round((float) $d['price'], 2) : $l->price;
        if ($price > $l->price) {
            $price = $l->price;
        }
        $way = $d['way'];
        if (! $l->{$way}) {
            $this->no($way === 'delivery' ? 'This farm does not deliver.' : 'This farm only delivers.', 'way');
        }
        if ($way === 'delivery' && empty($d['address'])) {
            $this->no('Type where it must be delivered.', 'address');
        }
        if (! empty($d['wanted_on']) && $l->ready_on && Carbon::parse($d['wanted_on'])->lt($l->ready_on)) {
            $this->no('It is ready from '.$l->ready_on->format('j F').'.', 'wanted_on');
        }
        if (MarketOrder::of($u)->where('listing_id', $l->id)->where('status', 'asked')->exists()) {
            $this->no('You already asked for this. Wait for the answer, or change that order.');
        }

        return DB::transaction(function () use ($u, $l, $d, $n, $price, $way) {
            $o = Hq::as($l->farm, fn () => MarketOrder::create(['number' => 'M'.now()->format('ym').'-'.strtoupper(Str::random(5)), 'listing_id' => $l->id, 'buyer_id' => $u->id, 'quantity' => $n, 'price' => $price, 'asked' => $l->price, 'way' => $way, 'delivery_fee' => $way === 'delivery' ? $l->delivery_fee : 0, 'address' => $way === 'delivery' ? $d['address'] : null, 'name' => $d['name'], 'phone' => $d['phone'], 'wanted_on' => $d['wanted_on'] ?? null, 'note' => $d['note'] ?? null, 'deposit' => $l->deposit, 'turn' => 'farm', 'status' => 'asked']));
            $low = $price < $l->price;
            $this->tellFarm($o, $low ? "Offer for {$l->title}: ".money($price)." a {$l->unit}" : "Order for {$l->title}", self::n($n)." {$l->unit}, ".money($o->total()).'. Answer within '.self::DAYS.' days.', true);

            return $o;
        });
    }

    private static function n(float $n): string
    {
        return rtrim(rtrim(number_format($n, 2, '.', ' '), '0'), '.');
    }

    private function tellFarm(MarketOrder $o, string $title, ?string $body = null, bool $urgent = false): void
    {
        $farm = Farm::find($o->farm_id);
        Notify::farm($farm, 'market', 'market', $title, $body, "/admin/market/orders/{$o->id}", false);
    }

    private function tellBuyer(MarketOrder $o, string $title, ?string $body = null): void
    {
        Notify::send([$o->buyer_id], 'market', $title, $body, "/buyer/orders/{$o->id}");
    }

    /** @param string $side farm or buyer */
    public function act(MarketOrder $order, string $side, string $do, array $d = []): MarketOrder
    {
        return DB::transaction(function () use ($order, $side, $do, $d) {
            $o = MarketOrder::withoutGlobalScope('farm')->lockForUpdate()->findOrFail($order->id);
            $l = Listing::withoutGlobalScope('farm')->lockForUpdate()->findOrFail($o->listing_id);
            $farm = $side === 'farm';
            $must = function (array $from, bool $right = true) use ($o) {
                in_array($o->status, $from, true) && $right || $this->no('This order has moved on. Look at it again.', 'order');
            };
            $tell = fn (string $title, ?string $body = null) => $farm ? $this->tellBuyer($o, $title, $body) : $this->tellFarm($o, $title, $body);
            $what = self::n($o->quantity)." {$l->unit}: {$l->title}";
            switch ($do) {
                case 'accept':
                    $must(['asked'], $o->turn === $side);
                    if ($o->quantity > $l->quantity) {
                        $this->no('Only '.self::n($l->quantity)." {$l->unit} are left.", 'order');
                    }
                    $left = round($l->quantity - $o->quantity, 2);
                    $l->update(['quantity' => $left] + ($left <= 0 && $l->status === 'live' ? ['status' => 'sold'] : []));
                    $o->update(['status' => 'accepted', 'accepted_at' => now()]);
                    $tell("Agreed: $what", $farm ? 'You can now see how to pay, and the phone number of the farm.' : 'The buyer agreed. You can now see their phone number.');
                    break;
                case 'offer':
                    $must(['asked'], $o->turn === $side);
                    $p = round((float) $d['price'], 2);
                    if ($p <= 0 || $p == $o->price) {
                        $this->no('Type another price.', 'price');
                    }
                    $o->update(['price' => $p, 'turn' => $farm ? 'buyer' : 'farm', 'updated_at' => now()]);
                    $tell('New price for '.$l->title.': '.money($p)." a {$l->unit}", 'Accept it, offer another, or say no.');
                    break;
                case 'refuse':
                    $must(['asked'], $farm);
                    $o->update(['status' => 'refused', 'reason' => $d['reason'] ?? null]);
                    $tell("Not possible: $what", $d['reason'] ?? null);
                    break;
                case 'cancel':
                    $must($farm ? ['accepted', 'ready'] : ['asked', 'accepted', 'ready']);
                    if ($o->agreed()) {
                        $l->update(['quantity' => round($l->quantity + $o->quantity, 2)] + ($l->status === 'sold' ? ['status' => 'live'] : []));
                    }
                    $o->update(['status' => 'cancelled', 'reason' => $d['reason'] ?? null]);
                    $tell("Cancelled: $what", trim(($d['reason'] ?? '').($o->paid > 0 ? ' '.money($o->paid).' was paid and must be given back.' : '')) ?: null);
                    break;
                case 'paying':
                    $must(['accepted', 'ready', 'handed'], ! $farm);
                    $o->update(['paid_said_at' => now(), 'paid_ref' => $d['paid_ref'] ?? null]);
                    $tell("The buyer says it is paid: $what", 'Check your account'.(! empty($d['paid_ref']) ? " for {$d['paid_ref']}" : '').', then press "Money received".');
                    break;
                case 'paid':
                    $must(['accepted', 'ready', 'handed', 'done'], $farm);
                    $sum = round((float) $d['amount'], 2);
                    if ($sum <= 0 || $o->paid + $sum > $o->total() + .005) {
                        $this->no('Type an amount up to '.money($o->total() - $o->paid).'.', 'amount');
                    }
                    $o->update(['paid' => round($o->paid + $sum, 2)]);
                    $tell('The farm received '.money($sum), $o->paid < $o->total() ? 'Still to pay: '.money($o->total() - $o->paid).'.' : 'All is paid. Thank you.');
                    break;
                case 'ready':
                    $must(['accepted'], $farm);
                    $this->free($l);
                    $o->update(['status' => 'ready']);
                    $tell($o->way === 'delivery' ? "On its way: $what" : "Ready to fetch: $what");
                    break;
                case 'handed':
                    $must(['accepted', 'ready'], $farm);
                    $this->free($l);
                    $o->update(['status' => 'handed', 'handed_at' => now()]);
                    $this->sold($l);
                    $tell("Did you get it? $what", 'Press "I have it", or tell us what is wrong.');
                    break;
                case 'received':
                    $must(['accepted', 'ready', 'handed'], ! $farm);
                    $o->status === 'handed' || $this->sold($l);
                    $o->update(['status' => 'done', 'handed_at' => $o->handed_at ?? now(), 'done_at' => now(), 'problem' => null]);
                    $tell("The buyer has it: $what");
                    break;
                case 'problem':
                    $must(['accepted', 'ready', 'handed', 'done'], ! $farm);
                    $o->update(['problem' => $d['problem']]);
                    $tell("A problem with $what", $d['problem']);
                    Notify::team("Problem with market order {$o->number}", $d['problem'], '/platform/market/orders/'.$o->id);
                    break;
                default:
                    abort(404);
            }

            return $o;
        });
    }

    private function free(Listing $l): void
    {
        $wait = ! empty($l->def()['food']) ? $this->wait($l) : null;
        if ($wait) {
            $this->no('Medicine was given. This may not be eaten before '.$wait->format('j F Y').', so do not hand it over yet.', 'order');
        }
    }

    /** Named animals leave the register when they are handed over. */
    private function sold(Listing $l): void
    {
        if ($l->animals && $l->quantity <= 0) {
            Hq::as($l->farm, fn () => \App\Models\Animal::whereIn('id', $l->animals)->where('status', 'active')->update(['status' => 'sold']));
        }
    }

    /** Writes a finished sale in the farm's own books. */
    public function book(MarketOrder $o, ?int $cash): Invoice
    {
        if ($o->invoice_id || ! in_array($o->status, ['handed', 'done'], true)) {
            $this->no('This sale is in your books already, or not handed over yet.', 'order');
        }

        return DB::transaction(function () use ($o, $cash) {
            $l = $o->listing;
            $ledger = app(Ledger::class);
            $who = Contact::where('kind', 'customer')->where('phone', $o->phone)->first() ?? Contact::create(['kind' => 'customer', 'name' => $o->name, 'phone' => $o->phone]);
            $day = $o->handed_at->copy();
            $i = Invoice::create(['contact_id' => $who->id, 'direction' => 'sale', 'number' => $o->number, 'date' => $day->toDateString(), 'due_on' => $day->toDateString(), 'currency' => app(CurrentFarm::class)->farm->currency, 'exchange_rate' => 1]);
            $i->lines()->create(['description' => $l->title, 'quantity' => $o->quantity, 'unit_price' => $o->price, 'tax_rate' => 0, 'account_id' => $ledger->account($l->def()['books'])->id, 'cycle_id' => $l->cycle_id, 'item_id' => $l->item_id]);
            if ($o->delivery_fee > 0) {
                $i->lines()->create(['description' => 'Delivery', 'quantity' => 1, 'unit_price' => $o->delivery_fee, 'tax_rate' => 0, 'account_id' => $ledger->account('4100')->id]);
            }
            // Food was checked before it was handed over. A buyer of live animals was told the waiting time.
            $ledger->postInvoice($i, true);
            if ($o->paid > 0 && $cash) {
                $ledger->pay($i->fresh(), now()->toDateString(), $o->paid, $cash, 1, $o->paid_ref);
            }
            $o->update(['invoice_id' => $i->id]);

            return $i;
        });
    }

    // ---- Talking --------------------------------------------------------------------
    public function chat(User $u, Listing $l): MarketChat
    {
        $this->mayBuy($u, $l->farm_id);

        return MarketChat::of($u)->where('listing_id', $l->id)->first() ?? Hq::as($l->farm, fn () => MarketChat::create(['listing_id' => $l->id, 'buyer_id' => $u->id]));
    }

    public function say(MarketChat $c, User $u, bool $farm, string $body): void
    {
        if ($c->blocked) {
            $this->no('This conversation is closed.');
        }
        $c->messages()->create(['user_id' => $u->id, 'from_farm' => $farm, 'body' => $body]);
        $c->forceFill([$farm ? 'new_buyer' : 'new_farm' => true, 'updated_at' => now()])->save();
        $about = $c->listing->title;
        $farm
            ? Notify::send([$c->buyer_id], 'market', $c->farm->name." wrote about $about", $body, "/buyer/chats/{$c->id}")
            : Notify::farm($c->farm, 'market', 'market', $u->shownName()." asks about $about", $body, "/admin/market/chats/{$c->id}");
    }

    public function review(MarketOrder $o, bool $ofFarm, int $stars, ?string $body): void
    {
        if (! in_array($o->status, ['handed', 'done'], true) || $o->handed_at->lt(now()->subDays(60))) {
            $this->no('You can rate for 60 days after it was handed over.', 'stars');
        }
        MarketReview::updateOrCreate(['market_order_id' => $o->id, 'of_farm' => $ofFarm], ['farm_id' => $o->farm_id, 'buyer_id' => $o->buyer_id, 'stars' => $stars, 'body' => $body]);
        $ofFarm ? $this->tellFarm($o, "You got $stars of 5 stars", $body) : $this->tellBuyer($o, "The farm gave you $stars of 5 stars", $body);
    }

    // ---- By the clock ---------------------------------------------------------------
    public function daily(): int
    {
        $n = 0;
        foreach (MarketOrder::withoutGlobalScope('farm')->with('listing')->where('status', 'asked')->where('updated_at', '<', now()->subDays(self::DAYS))->get() as $o) {
            $o->update(['status' => 'expired']);
            $o->turn === 'farm' ? $this->tellBuyer($o, "No answer from the farm: {$o->listing->title}", 'Look for another farm that sells it.') : $this->tellFarm($o, "The buyer did not answer: {$o->listing->title}");
            $n++;
        }
        // Handed over, and the buyer said nothing.
        foreach (MarketOrder::withoutGlobalScope('farm')->where('status', 'handed')->whereNull('problem')->where('handed_at', '<', now()->subDays(4))->get() as $o) {
            $o->update(['status' => 'done', 'done_at' => now()]);
            $n++;
        }
        foreach (Listing::withoutGlobalScope('farm')->with('farm.subscription')->where('status', 'live')->get() as $l) {
            if ($l->ends_on && $l->ends_on->lt(today())) {
                $l->update(['status' => 'ended']);
                Notify::farm($l->farm, 'market', 'market', "{$l->title} is no longer shown", 'Its last day has passed. Open it to show it longer.', "/admin/market/{$l->id}", false, "ended|{$l->id}|{$l->ends_on->format('ymd')}");
            } elseif (! in_array($l->farm->subscription?->state(), ['active', 'trial', 'grace'], true)) {
                $l->update(['status' => 'paused']);
            }
        }

        return $n;
    }
}
