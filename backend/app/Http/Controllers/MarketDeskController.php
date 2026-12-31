<?php

namespace App\Http\Controllers;

use App\Models\Buyer;
use App\Models\Listing;
use App\Models\MarketOrder;
use App\Models\MarketReport;
use App\Models\MarketReview;
use App\Services\Notify;
use Illuminate\Http\Request;

/** Our own team looks after the market: reports, problems, and what is taken down. */
class MarketDeskController extends Controller
{
    public function index(Request $request)
    {
        $all = fn () => Listing::withoutGlobalScope('farm');
        $orders = fn () => MarketOrder::withoutGlobalScope('farm');
        $q = trim((string) $request->query('q'));

        return view('platform.market', [
            'q' => $q, 'live' => Listing::open()->count(), 'buyers' => Buyer::count(), 'open' => $orders()->whereIn('status', MarketOrder::OPEN)->count(),
            'sum' => $orders()->where('status', 'done')->where('done_at', '>', now()->subDays(30))->get()->sum(fn ($o) => $o->total()),
            'reports' => MarketReport::with(['listing.farm', 'user'])->whereNull('done_at')->latest('id')->limit(100)->get(),
            'problems' => $orders()->with(['listing', 'farm', 'buyer'])->whereNotNull('problem')->whereIn('status', MarketOrder::OPEN)->latest('updated_at')->limit(100)->get(),
            'list' => $all()->with('farm')->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('title', 'like', "%$q%")->orWhereHas('farm', fn ($f) => $f->where('name', 'like', "%$q%"))))->where('status', '!=', 'draft')->latest('id')->paginate(40)->withQueryString(),
        ]);
    }

    public function order(int $id)
    {
        $o = MarketOrder::withoutGlobalScope('farm')->with(['listing', 'farm', 'buyer', 'reviews'])->findOrFail($id);

        return view('platform.market-order', ['o' => $o, 'l' => $o->listing, 'b' => Buyer::find($o->buyer_id)]);
    }

    public function act(Request $request, string $what, int $id)
    {
        if ($what === 'take-down') {
            $why = $request->validate(['why' => 'required|string|max:200'])['why'];
            $l = Listing::withoutGlobalScope('farm')->with('farm')->findOrFail($id);
            $l->update(['status' => 'hidden', 'hidden' => $why]);
            MarketReport::where('listing_id', $id)->whereNull('done_at')->update(['done_at' => now()]);
            Notify::farm($l->farm, 'market', 'market', "We took down: {$l->title}", $why, "/admin/market/{$l->id}");

            return back()->with('ok', 'Taken down. The farm has been told why.');
        }
        if ($what === 'put-back') {
            Listing::withoutGlobalScope('farm')->findOrFail($id)->update(['status' => 'paused', 'hidden' => null]);

            return back()->with('ok', 'The farm can put it up for sale again.');
        }
        if ($what === 'fine') {
            MarketReport::findOrFail($id)->update(['done_at' => now()]);

            return back()->with('ok', 'Marked as looked at.');
        }
        if ($what === 'review') {
            $r = MarketReview::findOrFail($id);
            $r->update(['hidden' => ! $r->hidden]);

            return back()->with('ok', $r->hidden ? 'Rating hidden.' : 'Rating shown.');
        }
        if ($what === 'bar') {
            $b = Buyer::firstOrCreate(['user_id' => $id]);
            $b->update(['barred_at' => $b->barred_at ? null : now()]);

            return back()->with('ok', $b->barred_at ? 'This person can no longer order.' : 'This person can order again.');
        }
        abort_unless($what === 'solved', 404);
        MarketOrder::withoutGlobalScope('farm')->findOrFail($id)->update(['problem' => null]);

        return back()->with('ok', 'Marked as solved.');
    }
}
