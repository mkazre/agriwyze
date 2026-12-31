<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\Product;
use App\Services\FeedPlan;
use App\Services\Store;
use App\Support\CurrentFarm;
use App\Support\Shelf;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The store as customers see it: public shop window, basket, checkout and orders. Also serves the phone. */
class StoreController extends Controller
{
    public function __construct(private Store $store, private CurrentFarm $at) {}

    /** Anyone on the farm can fill the basket. Placing an order needs someone trusted with money or stock. */
    private function buyer(): void
    {
        abort_unless($this->at->allows('stock') || $this->at->allows('settings'), 403, 'Ask the farm owner to place the order.');
    }

    public function window(Request $request)
    {
        return view('site.store', ['products' => $this->store->browse($request->string('q')->trim()->value(), $this->category($request))]);
    }

    private function category(Request $r): ?string
    {
        return isset(Product::CATEGORIES[$r->query('category')]) ? $r->query('category') : null;
    }

    public function index(Request $request)
    {
        $page = $this->store->browse($request->string('q')->trim()->value(), $this->category($request));

        return $request->is('api/*')
            ? ['products' => $page->getCollection()->map(fn ($p) => $this->data($p)), 'next' => $page->hasMorePages() ? $page->currentPage() + 1 : null, 'categories' => Product::CATEGORIES, 'basket' => (int) CartItem::sum('quantity')]
            : view('admin.store', ['products' => $page, 'store' => $this->store, 'basket' => (int) CartItem::sum('quantity')]);
    }

    private function data(Product $p): array
    {
        $price = $this->store->price($p);

        return $p->only('id', 'name', 'brand', 'category', 'description', 'prescription', 'withdrawal_days', 'milk_egg_withdrawal_days') + ['icon' => $p->icon(), 'pack' => $p->pack(), 'price' => Store::withTax($price, $p->tax_rate), 'full_price' => Store::withTax($p->price, $p->tax_rate), 'available' => $p->available(), 'partner' => (bool) $p->supplier?->isPartner(), 'image' => $p->image ? url("/store/photo/{$p->id}") : null];
    }

    public function photo(int $id)
    {
        $p = Product::findOrFail($id);
        abort_unless($p->image, 404);

        return Shelf::show($p->image, true, request()->boolean('s'), 'public, max-age=604800');
    }

    public function show(int $id)
    {
        $p = Product::onSale()->with('supplier')->findOrFail($id);

        return view('admin.product', ['p' => $p, 'price' => $this->store->price($p), 'left' => $p->available()]);
    }

    public function cart(Request $request)
    {
        if ($request->isMethod('post')) {
            $d = $request->validate(['product' => 'required|integer', 'quantity' => 'required|integer|min:0|max:100000', 'set' => 'nullable|boolean']);
            $this->store->put((int) $d['product'], (int) $d['quantity'], ! ($d['set'] ?? false));
            if (! $request->is('api/*')) {
                return back()->with('ok', ($d['set'] ?? false) ? 'Basket updated.' : 'Added to your basket.');
            }
        }
        $cart = $this->store->cart();

        return $request->is('api/*')
            ? collect($cart)->except('lines')->all() + ['lines' => $cart['lines']->map(fn ($l) => ['product' => $l->product->id, 'name' => $l->product->name, 'pack' => $l->product->pack(), 'icon' => $l->product->icon(), 'quantity' => $l->quantity, 'total' => round($l->net + $l->tax, 2)])]
            : view('admin.cart', $cart + ['cash' => Account::where('group', 'cash')->orderBy('code')->get(), 'farm' => $this->at->farm, 'user' => $request->user(), 'last' => Order::where('farm_id', $this->at->id())->latest('id')->first()]);
    }

    /** Puts a whole feeding plan's shopping list in the basket. */
    public function feeding(Request $request, FeedPlan $plans)
    {
        $type = $request->validate(['type' => ['required', Rule::in(array_keys(config('feeding.guides')))]])['type'];
        $plan = $plans->make($type, array_filter($request->validate(FeedPlan::rules()), fn ($v) => $v !== null));
        $added = 0;
        foreach ($this->store->forPlan($plan) as $m) {
            $left = $m->product->available();
            $n = $left === null ? $m->packs : min($left, $m->packs);
            if ($n > 0) {
                $this->store->put($m->product->id, $n);
                $added++;
            }
        }

        return $added ? redirect('/admin/store/cart')->with('ok', 'The feeds we stock are in your basket. Check the amounts.') : back()->withErrors(['store' => 'None of these feeds are in stock now.']);
    }

    public function checkout(Request $request)
    {
        $this->buyer();
        $d = $request->validate(['contact_name' => 'required|string|max:120', 'phone' => 'required|string|max:40', 'address' => 'required|string|max:1000', 'paid_from' => ['nullable', Rule::exists('accounts', 'code')->where('farm_id', $this->at->id())->where('group', 'cash')], 'prescription' => 'nullable|file|mimes:jpg,jpeg,png,webp,pdf|max:8192']);
        $file = $request->file('prescription') ? Shelf::paper($request->file('prescription'), 'prescriptions', 'prescription') : null;
        $charge = $this->store->place($this->at->farm, $request->user()->id, ['contact_name' => $d['contact_name'], 'phone' => $d['phone'], 'address' => $d['address'], 'paid_from' => $d['paid_from'] ?? '1010', 'prescription_file' => $file]);
        $link = BillingController::link($charge);

        return $request->is('api/*') ? response()->json(['number' => $charge->order->number, 'pay' => $link], 201) : redirect()->away($link);
    }

    private function mine()
    {
        return Order::with('lines')->where('farm_id', $this->at->id());
    }

    public function orders(Request $request)
    {
        if ($request->is('api/*')) {
            return ['orders' => $this->mine()->latest('id')->take(30)->get()->map(fn ($o) => $o->only('number', 'total', 'status', 'tracking') + ['label' => Order::STATUS[$o->status], 'date' => $o->created_at->toDateString(), 'items' => $o->lines->map(fn ($l) => "{$l->quantity} × {$l->name}"), 'pay' => $o->status === 'placed' && ($c = $o->charges()->where('status', 'pending')->first()) ? BillingController::link($c) : null])];
        }

        return view('admin.orders', ['orders' => $this->mine()->latest('id')->paginate(20)]);
    }

    public function order(string $number)
    {
        $o = $this->mine()->where('number', $number)->firstOrFail();
        $c = $o->charges()->latest('id')->first();

        return view('admin.order', ['o' => $o, 'pay' => $o->status === 'placed' && $c?->status === 'pending' ? BillingController::link($c) : null, 'c' => $c]);
    }

    public function orderAction(string $number, string $action)
    {
        $this->buyer();
        $o = $this->mine()->where('number', $number)->firstOrFail();
        if ($action === 'cancel') {
            // After payment only we can cancel, because money has to go back.
            abort_unless($o->status === 'placed', 422, 'This order is paid. Contact us to cancel it.');
            $this->store->advance($o, 'cancelled');
        } else {
            $this->store->advance($o, 'delivered');
        }

        return back()->with('ok', $action === 'cancel' ? 'Order cancelled.' : 'Thank you. The goods are now in your stock and accounts.');
    }
}
