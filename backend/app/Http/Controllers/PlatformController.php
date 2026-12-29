<?php

namespace App\Http\Controllers;

use App\Models\Charge;
use App\Models\Comment;
use App\Models\Farm;
use App\Models\Order;
use App\Models\Package;
use App\Models\PlatformSetting;
use App\Models\Post;
use App\Models\Product;
use App\Models\RevenueSchedule;
use App\Models\Subscription;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Billing;
use App\Services\Forum;
use App\Services\Reports;
use App\Services\Store;
use App\Support\Catalog;
use App\Support\Hq;
use App\Support\Instance;
use App\Support\Journey;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** The super admin panel: packages, customers, payments, store, suppliers and settings. */
class PlatformController extends Controller
{
    public function home(Reports $reports)
    {
        $subs = Subscription::with('package')->whereHas('farm', fn ($q) => $q->where('kind', 'farm'))->get();
        $states = $subs->countBy(fn ($s) => $s->state());
        $paying = $subs->filter(fn ($s) => ! $s->free && $s->period_end && in_array($s->state(), ['active', 'grace'], true));
        $month = Hq::books(fn () => $reports->profitAndLoss(now()->startOfMonth()->toDateString(), null));

        return view('platform.home', [
            'mrr' => $paying->sum(fn ($s) => $s->interval === 'year' ? $s->price / 12 : $s->price), 'paying' => $paying->count(), 'states' => $states, 'month' => $month, 'ahead' => RevenueSchedule::sum(DB::raw('amount - recognised')),
            'byPackage' => $subs->groupBy('package.name')->map->count(), 'review' => Charge::where('status', 'review')->count(), 'toPack' => Order::whereIn('status', ['paid', 'packed'])->count(), 'scripts' => Order::where('status', 'paid')->where('prescription_status', 'waiting')->count(),
            'tickets' => \App\Models\Ticket::where('status', 'open')->count(), 'reports' => DB::table('reports')->whereNull('resolved_at')->count(), 'ending' => $subs->filter(fn ($s) => ! $s->free && $s->endsAt()?->isBetween(now(), now()->addDays(7)))->count(), 'attention' => PlatformSetting::where('key', 'like', 'attention.%')->get(), 'monthly' => Hq::books(fn () => $reports->monthly()),
            'steps' => collect(Journey::platformSetup())->where('done', false),
        ]);
    }

    public function start(Request $request, Journey $journey)
    {
        return view('platform.start', ['steps' => Journey::platformSetup(), 'tour' => $journey->tourState($request->user()), 'resume' => $journey->resume($request->user(), true)]);
    }

    public function tourDone(Request $request, Journey $journey)
    {
        $journey->finishTour($request->user());

        return redirect('/platform');
    }

    public function dismiss(string $key)
    {
        PlatformSetting::where('key', "attention.$key")->delete();

        return back();
    }

    // ---- Packages -------------------------------------------------------------
    public function packages()
    {
        return view('platform.packages', ['packages' => Package::withCount('subscriptions')->orderBy('sort')->get(), 'all' => count(Catalog::keys())]);
    }

    public function package(?int $id = null)
    {
        $from = request()->integer('copy') ? Package::findOrFail(request()->integer('copy')) : null;

        return view('platform.package', ['p' => $id ? Package::withCount('subscriptions')->findOrFail($id) : null, 'from' => $from, 'groups' => Catalog::features(), 'limits' => collect(Catalog::limits())->groupBy('group', true)]);
    }

    public function savePackage(Request $request, ?int $id = null)
    {
        $p = $id ? Package::findOrFail($id) : new Package;
        $limits = Catalog::limits();
        $d = $request->validate(['name' => 'required|string|max:60', 'tagline' => 'nullable|string|max:160', 'description' => 'nullable|string|max:2000', 'price_month' => 'required|numeric|min:0|max:1000000', 'price_year' => 'required|numeric|min:0|max:10000000', 'trial_days' => 'required|integer|between:0,365', 'grace_days' => 'required|integer|between:0,90', 'sort' => 'required|integer|between:0,1000',
            'features' => 'array', 'features.*' => ['string', Rule::in(Catalog::keys())], 'limits' => 'array', 'limits.*' => 'nullable|integer|min:0|max:2000000000', 'limits.store_discount' => 'nullable|integer|between:0,100']);
        foreach (['public', 'highlight', 'everything'] as $flag) {
            $d[$flag] = $request->boolean($flag);
        }
        $d['features'] = array_values($d['features'] ?? []);
        $given = $d['limits'] ?? [];
        // An empty box means no limit; the store discount is the exception, where empty means none.
        $d['limits'] = collect($limits)->map(fn ($l, $k) => filled($given[$k] ?? null) ? (int) $given[$k] : ($k === 'store_discount' ? 0 : null))->all();
        if (! $id) {
            $d['slug'] = Str::slug($d['name']).(Package::where('slug', Str::slug($d['name']))->exists() ? '-'.Str::lower(Str::random(4)) : '');
        }
        $p->fill($d)->save();
        $p->touch();

        return redirect('/platform/packages')->with('ok', "{$p->name} is saved. Customers on it have the changes now. The price they agreed to stays until they renew.");
    }

    public function deletePackage(int $id)
    {
        $p = Package::withCount('subscriptions')->findOrFail($id);
        if ($p->subscriptions_count || Charge::where('package_id', $id)->exists()) {
            return back()->withErrors(['package' => 'Customers use or have paid for this package. Take it off the website instead.']);
        }
        $p->delete();

        return redirect('/platform/packages')->with('ok', 'Deleted.');
    }

    // ---- Customers ------------------------------------------------------------
    public function customers(Request $request)
    {
        $like = '%'.addcslashes($request->string('q')->trim()->value(), '%_\\').'%';

        return view('platform.customers', ['farms' => Farm::with(['subscription.package', 'users'])->where('kind', 'farm')
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('subdomain', 'like', $like)->orWhereHas('users', fn ($u) => $u->where('email', 'like', $like)->orWhere('name', 'like', $like))))
            ->when($request->integer('package'), fn ($q, $id) => $q->whereHas('subscription', fn ($s) => $s->where('package_id', $id)))->latest('id')->paginate(40)->withQueryString(), 'packages' => Package::orderBy('sort')->get()]);
    }

    public function customer(int $id)
    {
        $f = Farm::with(['subscription.package', 'users'])->where('kind', 'farm')->findOrFail($id);
        $used = Hq::as($f, fn () => collect(Catalog::limits())->filter(fn ($l) => ! in_array($l['per'], ['value', 'each'], true))->map(fn ($l, $k) => app(\App\Support\Access::class)->used($k))->all());

        return view('platform.customer', ['f' => $f, 's' => $f->subscription, 'used' => $used, 'packages' => Package::orderBy('sort')->get(), 'groups' => Catalog::features(), 'limits' => collect(Catalog::limits())->groupBy('group', true), 'charges' => Charge::where('farm_id', $id)->latest('id')->take(20)->get(), 'orders' => Order::where('farm_id', $id)->latest('id')->take(10)->get()]);
    }

    public function saveCustomer(Request $request, int $id, string $what)
    {
        $f = Farm::with('subscription')->where('kind', 'farm')->findOrFail($id);
        $s = $f->subscription;
        if ($what === 'plan') {
            $d = $request->validate(['package_id' => 'required|exists:packages,id', 'interval' => 'required|in:month,year', 'price' => 'required|numeric|min:0', 'ends' => 'nullable|date']);
            $free = $request->boolean('free');
            $ends = isset($d['ends']) ? \Illuminate\Support\Carbon::parse($d['ends'])->endOfDay() : null;
            $s->update(['package_id' => $d['package_id'], 'interval' => $d['interval'], 'price' => $d['price'], 'free' => $free, 'last_notice' => null]
                // A date set by hand moves the paid period if there is one, otherwise the trial.
                + ($s->period_end ? ['period_end' => $ends ?? $s->period_end] : ['trial_ends_at' => $ends ?? $s->trial_ends_at]));
        } elseif ($what === 'address') {
            $f->update($request->validate(['subdomain' => Instance::rules($f->id)]));
        } elseif ($what === 'pause') {
            $s->update($s->suspended_at ? ['suspended_at' => null, 'suspended_reason' => null] : ['suspended_at' => now(), 'suspended_reason' => $request->validate(['reason' => 'nullable|string|max:200'])['reason'] ?? null]);
        } else {
            $d = $request->validate(['features' => 'array', 'features.*' => 'nullable|in:on,off', 'limits' => 'array', 'limits.*' => 'nullable|string|max:12']);
            $keys = array_flip(Catalog::keys());
            $features = collect(array_intersect_key($d['features'] ?? [], $keys))->filter()->map(fn ($v) => $v === 'on')->all();
            $limits = [];
            foreach (array_intersect_key($d['limits'] ?? [], Catalog::limits()) as $k => $v) {
                if (blank($v)) {
                    continue;
                }
                if (! ctype_digit($v) && strtolower($v) !== 'none') {
                    return back()->withInput()->withErrors(['limits' => Catalog::label($k).': type a number, or "none" for no limit.']);
                }
                $limits[$k] = ctype_digit($v) ? (int) $v : null;
            }
            $s->update(['features' => $features ?: null, 'limits' => $limits ?: null]);
        }

        return back()->with('ok', 'Saved. It works for this customer straight away.');
    }

    // ---- Payments -------------------------------------------------------------
    public function payments(Request $request)
    {
        return view('platform.payments', ['charges' => Charge::with(['farm', 'supplier', 'user'])->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))->orderByRaw("CASE WHEN status = 'review' THEN 0 ELSE 1 END")->latest('id')->paginate(40)->withQueryString()]);
    }

    public function payment(Request $request, int $id, string $action, Billing $billing)
    {
        $c = Charge::findOrFail($id);
        if ($action === 'approve') {
            $billing->settle($c, 'manual', $c->payer_reference);
        } elseif ($action === 'refuse') {
            abort_unless($c->status === 'review', 422);
            $c->update(['status' => 'pending', 'gateway' => null, 'payer_reference' => null]);
        }

        return back()->with('ok', $action === 'approve' ? 'Payment recorded and posted to your books.' : 'Sent back. The customer can pay again.');
    }

    public function recognise(Billing $billing)
    {
        return back()->with('ok', 'Income of '.money($billing->recognise(today())).' moved from "paid ahead" to income.');
    }

    /** Opens our own accounts. Administrators are added to them on first use. */
    public function books(Request $request)
    {
        $hq = Hq::farm();
        $hq->users()->syncWithoutDetaching([$request->user()->id => ['role' => 'owner']]);

        return AuthController::open($request, $request->user(), $hq);
    }

    // ---- Suppliers ------------------------------------------------------------
    public function suppliers()
    {
        return view('platform.suppliers', ['suppliers' => Supplier::withCount('products')->orderBy('name')->get()]);
    }

    public function supplier(?int $id = null)
    {
        $s = $id ? Supplier::with(['payouts' => fn ($q) => $q->latest('date')->take(12)])->findOrFail($id) : null;

        return view('platform.supplier', ['s' => $s, 'owed' => $s?->owed() ?? 0, 'due' => $s ? Charge::where('supplier_id', $s->id)->latest('id')->take(10)->get() : collect()]);
    }

    public function saveSupplier(Request $request, ?int $id = null)
    {
        $d = $request->validate(['name' => 'required|string|max:160', 'contact_person' => 'nullable|string|max:120', 'email' => 'nullable|email|max:190', 'phone' => 'nullable|string|max:40', 'licence' => 'nullable|string|max:120', 'commission_percent' => 'required|numeric|between:0,100', 'member_discount' => 'required|numeric|between:0,100', 'partner_fee' => 'required|numeric|min:0', 'partner_interval' => 'required|in:month,year', 'notes' => 'nullable|string|max:3000']) + ['active' => $request->boolean('active')];
        $s = $id ? tap(Supplier::findOrFail($id))->update($d) : Supplier::create($d);

        return redirect("/platform/suppliers/{$s->id}")->with('ok', 'Saved.');
    }

    public function supplierAction(Request $request, int $id, string $action, Billing $billing, Store $store)
    {
        $s = Supplier::findOrFail($id);
        if ($action === 'fee') {
            if ($s->partner_fee <= 0) {
                return back()->withErrors(['fee' => 'Set the partner fee first.']);
            }
            $c = $billing->charge('partner', $s->partner_fee, "Preferred partner, one {$s->partner_interval}: {$s->name}", ['supplier_id' => $s->id, 'interval' => $s->partner_interval]);

            return back()->with('ok', 'Partner fee created. Send this payment link: '.BillingController::link($c));
        }
        $d = $request->validate(['amount' => 'required|numeric|min:0.01', 'date' => 'required|date|before_or_equal:today', 'reference' => 'nullable|string|max:120']);
        $store->payout($s, (float) $d['amount'], $d['date'], $d['reference'] ?? null);

        return back()->with('ok', 'Payment to the supplier is in your books.');
    }

    // ---- Products and orders ----------------------------------------------------
    public function products(Request $request)
    {
        $like = '%'.addcslashes($request->string('q')->trim()->value(), '%_\\').'%';

        return view('platform.products', ['products' => Product::with('supplier')->when($request->filled('q'), fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('sku', 'like', $like)))->orderBy('name')->paginate(40)->withQueryString()]);
    }

    public function product(?int $id = null)
    {
        $feeds = collect(config('feeding.feeds'))->map(fn ($f) => $f['name'] ?? $f[0] ?? '')->all();

        return view('platform.product', ['p' => $id ? Product::findOrFail($id) : null, 'suppliers' => Supplier::orderBy('name')->get(), 'feeds' => $feeds]);
    }

    public function saveProduct(Request $request, ?int $id = null)
    {
        $d = $request->validate(['sku' => ['required', 'string', 'max:40', Rule::unique('products')->ignore($id)], 'name' => 'required|string|max:160', 'brand' => 'nullable|string|max:120', 'category' => ['required', Rule::in(array_keys(Product::CATEGORIES))], 'species' => 'nullable|string|max:160', 'description' => 'nullable|string|max:5000', 'pack_size' => 'required|numeric|min:0.001', 'pack_unit' => 'required|string|max:20',
            'price' => 'required|numeric|min:0.01', 'member_price' => 'nullable|numeric|min:0.01|lte:price', 'tax_rate' => 'required|numeric|between:0,100', 'fulfilment' => 'required|in:own,supplier', 'supplier_id' => 'nullable|required_if:fulfilment,supplier|exists:suppliers,id', 'supplier_stock' => 'nullable|integer|min:0', 'active_ingredient' => 'nullable|string|max:160', 'withdrawal_days' => 'required|integer|between:0,365', 'milk_egg_withdrawal_days' => 'required|integer|between:0,365',
            'feed_key' => ['nullable', Rule::in(array_keys(config('feeding.feeds')))], 'photo' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120']);
        foreach (['white_label', 'prescription', 'active'] as $f) {
            $d[$f] = $request->boolean($f);
        }
        unset($d['photo']);
        $p = $id ? Product::findOrFail($id) : new Product;
        if ($request->file('photo')) {
            $d['image'] = $request->file('photo')->store('products');
        }
        $p->fill($d)->save();

        return redirect("/platform/products/{$p->id}")->with('ok', 'Saved.');
    }

    public function restock(Request $request, int $id, Store $store)
    {
        $p = Product::findOrFail($id);
        abort_unless($p->fulfilment === 'own', 422, 'This product is sent by its supplier.');
        $d = $request->validate(['packs' => 'required|integer|min:1', 'unit_cost' => 'required|numeric|min:0.01', 'from' => 'nullable|string|max:160']);
        $store->restock($p, (float) $d['packs'], (float) $d['unit_cost'], $d['from'] ?? null);

        return back()->with('ok', "{$d['packs']} packs are in stock, with a bill in your books.");
    }

    public function orders(Request $request)
    {
        return view('platform.orders', ['orders' => Order::with(['farm', 'lines.supplier'])->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))->latest('id')->paginate(30)->withQueryString()]);
    }

    public function order(int $id)
    {
        return view('platform.order', ['o' => Order::with(['farm', 'lines.supplier', 'lines.product', 'user', 'charges'])->findOrFail($id)]);
    }

    public function orderAction(Request $request, int $id, string $action, Store $store)
    {
        $o = Order::findOrFail($id);
        if (in_array($action, ['approve', 'refuse'], true)) {
            $o->update(['prescription_status' => $action === 'approve' ? 'approved' : 'refused']);

            return back()->with('ok', $action === 'approve' ? 'Prescription approved.' : 'Prescription refused. Cancel the order, or ask the customer for a new one.');
        }
        $store->advance($o, $action, $request->validate(['tracking' => 'nullable|string|max:200'])['tracking'] ?? null);

        return back()->with('ok', $action === 'cancelled' && $o->charges()->where('status', 'refunded')->exists() ? 'Cancelled, and the refund is in your books. Now send the money back yourself, in Paynow or from your bank.' : 'Order updated.');
    }

    public function prescription(int $id)
    {
        return Storage::download(Order::findOrFail($id)->prescription_file ?? abort(404));
    }

    // ---- Community and settings ---------------------------------------------------
    public function reports()
    {
        $rows = DB::table('reports')->whereNull('resolved_at')->selectRaw('target, target_id, COUNT(*) AS n, GROUP_CONCAT(reason) AS reasons')->groupBy('target', 'target_id')->orderByDesc('n')->limit(100)->get()
            ->map(function ($r) {
                $r->item = $r->target === 'post' ? Post::with(['user', 'community'])->find($r->target_id) : Comment::with(['user', 'post.community'])->find($r->target_id);

                return $r;
            })->filter(fn ($r) => $r->item);

        return view('platform.reports', ['rows' => $rows]);
    }

    public function moderate(Request $request, string $target, int $id, string $action, Forum $forum)
    {
        $request->user()->is_staff = true; // administrators may moderate every community
        $forum->moderate($target === 'post' ? Post::findOrFail($id) : Comment::findOrFail($id), $request->user(), $action);

        return back()->with('ok', 'Done.');
    }

    public const SETTINGS = ['company' => 'Company name', 'email' => 'Support email', 'phone' => 'Support phone or WhatsApp', 'tax_rate' => 'Tax on subscriptions (%)', 'pay_details' => 'How to pay by bank or mobile money'];

    public function settings()
    {
        return view('platform.settings', ['set' => PlatformSetting::pluck('value', 'key'), 'admins' => User::where('is_super', true)->orderBy('name')->get(), 'paynow' => \App\Services\Paynow::ready(), 'ai' => filled(config('services.anthropic.key')), 'mail' => config('mail.default')]);
    }

    public function saveSettings(Request $request)
    {
        $d = $request->validate(['company' => 'required|string|max:160', 'email' => 'required|email|max:190', 'phone' => 'nullable|string|max:60', 'tax_rate' => 'nullable|numeric|between:0,100', 'pay_details' => 'nullable|string|max:3000']);
        foreach ($d as $k => $v) {
            PlatformSetting::put($k, $v === null ? null : (string) $v);
        }

        return back()->with('ok', 'Saved.');
    }

    public function admin(Request $request)
    {
        $d = $request->validate(['email' => 'required|email', 'password' => 'required|current_password', 'remove' => 'nullable|boolean']);
        $u = AuthController::find($d['email']);
        if (! $u) {
            return back()->withErrors(['email' => 'They need an account first. Ask them to create one.']);
        }
        if ($request->boolean('remove') && $u->id === $request->user()->id) {
            return back()->withErrors(['email' => 'You cannot remove yourself.']);
        }
        $u->forceFill(['is_super' => ! $request->boolean('remove')])->save();
        if ($request->boolean('remove')) {
            Hq::farm()->users()->detach($u->id);
        }

        return back()->with('ok', $request->boolean('remove') ? 'Removed.' : "{$u->name} is now an administrator.");
    }
}
