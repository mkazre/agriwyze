<?php

namespace App\Services;

use App\Mail\Notice;
use App\Models;
use App\Models\CartItem;
use App\Models\Charge;
use App\Models\Contact;
use App\Models\Farm;
use App\Models\Invoice;
use App\Models\Item;
use App\Models\Order;
use App\Models\Product;
use App\Support\Access;
use App\Support\Hq;
use App\Support\Instance;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/** The online store: member prices, orders, and what a delivery does to both sets of books. */
class Store
{
    public function __construct(private Ledger $ledger, private Access $access) {}

    /** The best of the package discount, the supplier's member discount and a set member price. Before tax. */
    public function price(Product $p): float
    {
        $percent = max((float) ($this->access->subscription()?->limit('store_discount') ?? 0), $p->supplier?->isPartner() ? $p->supplier->member_discount : 0);

        return round(min($p->price * (1 - min(100, $percent) / 100), $p->member_price ?? INF), 2);
    }

    public static function withTax(float $net, float $rate): float
    {
        return round($net + round($net * $rate / 100, 2), 2);
    }

    /** Partner suppliers come first and are always labelled as partners. */
    public function browse(?string $search, ?string $category, ?string $species = null): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        $like = '%'.addcslashes((string) $search, '%_\\').'%';

        return Product::onSale()->with('supplier')
            ->when($category, fn ($q, $c) => $q->where('category', $c))
            ->when($species, fn ($q, $s) => $q->where('species', 'like', '%'.addcslashes($s, '%_\\').'%'))
            ->when($search, fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('brand', 'like', $like)->orWhere('active_ingredient', 'like', $like)->orWhere('description', 'like', $like)))
            ->orderByRaw('CASE WHEN EXISTS (SELECT 1 FROM suppliers s WHERE s.id = products.supplier_id AND s.partner_until >= ?) THEN 0 ELSE 1 END', [today()->toDateString()])
            ->orderBy('name')->paginate(24)->withQueryString();
    }

    public function put(int $productId, int $quantity, bool $add = false): void
    {
        $product = Product::onSale()->findOrFail($productId);
        $row = CartItem::where('product_id', $productId)->first();
        $quantity = max(0, ($add && $row ? $row->quantity : 0) + $quantity);
        if ($quantity === 0) {
            $row?->delete();

            return;
        }
        $left = $product->available();
        if ($left !== null && $quantity > $left) {
            throw ValidationException::withMessages(['quantity' => $left ? "Only {$left} of {$product->name} can be ordered now." : "{$product->name} is out of stock."]);
        }
        $row ? $row->update(['quantity' => $quantity]) : CartItem::create(['product_id' => $productId, 'quantity' => $quantity]);
    }

    /** @return array{lines: Collection, subtotal: float, discount: float, tax: float, total: float, prescription: bool} */
    public function cart(): array
    {
        $lines = CartItem::with('product.supplier')->get()->filter(fn ($c) => $c->product?->active)->map(function ($c) {
            $unit = $this->price($c->product);
            $net = round($unit * $c->quantity, 2);

            return (object) ['id' => $c->id, 'product' => $c->product, 'quantity' => $c->quantity, 'unit' => $unit, 'net' => $net, 'tax' => round($net * $c->product->tax_rate / 100, 2), 'saved' => round(($c->product->price - $unit) * $c->quantity, 2)];
        })->values();
        $net = round($lines->sum('net'), 2);
        $tax = round($lines->sum('tax'), 2);

        return ['lines' => $lines, 'subtotal' => $net, 'discount' => round($lines->sum('saved'), 2), 'tax' => $tax, 'total' => round($net + $tax, 2), 'prescription' => $lines->contains(fn ($l) => $l->product->prescription)];
    }

    public function place(Farm $farm, ?int $userId, array $to): Charge
    {
        $this->access->need('orders');

        return DB::transaction(function () use ($farm, $userId, $to) {
            // Locking the products stops two farms buying the last bag.
            Product::whereIn('id', CartItem::pluck('product_id'))->lockForUpdate()->get();
            $cart = $this->cart();
            if ($cart['lines']->isEmpty()) {
                throw ValidationException::withMessages(['cart' => 'Your basket is empty.']);
            }
            foreach ($cart['lines'] as $l) {
                $left = $l->product->available();
                if ($left !== null && $l->quantity > $left) {
                    throw ValidationException::withMessages(['cart' => $left ? "Only {$left} of {$l->product->name} can be ordered now." : "{$l->product->name} is out of stock."]);
                }
            }
            if ($cart['prescription'] && empty($to['prescription_file'])) {
                throw ValidationException::withMessages(['prescription' => 'Add a photo of the vet\'s prescription for the medicine in your basket.']);
            }
            $order = Order::create($to + ['number' => $this->number(), 'farm_id' => $farm->id, 'user_id' => $userId, 'prescription_status' => $cart['prescription'] ? 'waiting' : null] + collect($cart)->only('subtotal', 'discount', 'tax', 'total')->all());
            foreach ($cart['lines'] as $l) {
                $p = $l->product;
                $order->lines()->create(['product_id' => $p->id, 'supplier_id' => $p->supplier_id, 'name' => $p->name.', '.$p->pack(), 'fulfilment' => $p->fulfilment, 'quantity' => $l->quantity, 'unit_price' => $l->unit, 'tax_rate' => $p->tax_rate, 'net' => $l->net, 'tax' => $l->tax,
                    'commission' => $p->fulfilment === 'supplier' ? round($l->net * ($p->supplier->commission_percent ?? 0) / 100, 2) : 0]);
            }
            CartItem::query()->delete();

            return app(Billing::class)->charge('order', $cart['subtotal'], "Store order {$order->number}", ['farm_id' => $farm->id, 'user_id' => $userId, 'order_id' => $order->id], $cart['tax']);
        });
    }

    private function number(): string
    {
        do {
            $n = 'S'.now()->format('ymd').'-'.random_int(1000, 9999);
        } while (Order::where('number', $n)->exists());

        return $n;
    }

    public function paid(Order $order): void
    {
        $order->update(['status' => 'paid']);
    }

    /** Moves an order on. Sending it books the sale; delivery puts it into the farm's own stock and accounts. */
    public function advance(Order $order, string $to, ?string $tracking = null): void
    {
        DB::transaction(function () use ($order, $to, $tracking) {
            $order = Order::with(['lines.product', 'farm', 'user'])->lockForUpdate()->findOrFail($order->id);
            $from = ['packed' => ['paid'], 'shipped' => ['paid', 'packed'], 'delivered' => ['shipped'], 'cancelled' => ['placed', 'paid', 'packed']][$to] ?? [];
            if (! in_array($order->status, $from, true)) {
                throw ValidationException::withMessages(['status' => 'An order that is "'.lcfirst(Order::STATUS[$order->status]).'" cannot be moved to "'.lcfirst(Order::STATUS[$to]).'".']);
            }
            if (in_array($to, ['packed', 'shipped'], true) && in_array($order->prescription_status, ['waiting', 'refused'], true)) {
                throw ValidationException::withMessages(['status' => 'Check and approve the prescription before you send this medicine.']);
            }
            if ($to === 'shipped') {
                $this->bookSale($order);
            }
            if ($to === 'delivered') {
                $this->receive($order);
            }
            if ($to === 'cancelled') {
                foreach ($order->charges as $c) {
                    $c->status === 'paid' ? app(Billing::class)->refund($c, "order {$order->number} cancelled") : ($c->status === 'refunded' ?: $c->update(['status' => 'cancelled']));
                }
            }
            $order->update(['status' => $to] + ($tracking ? ['tracking' => $tracking] : []));
            if ($order->user) {
                Notify::send($order->user, 'store', "Order {$order->number}: ".lcfirst(Order::STATUS[$to]), $tracking ? "Tracking: {$tracking}" : null, "/admin/store/orders/{$order->number}", $order->farm, false, "order|{$order->id}|{$to}");
            }
            if ($order->user && $to !== 'packed') {
                Mail::to($order->user->email)->queue(new Notice("Order {$order->number}: ".lcfirst(Order::STATUS[$to]), [$to === 'cancelled' ? 'This order was cancelled. Any payment is being returned to you.' : 'Your order has moved on.', ...($tracking ? ["Tracking: {$tracking}"] : [])], Instance::url($order->farm, "/admin/store/orders/{$order->number}"), 'See the order'));
            }
        });
    }

    /** In our books: a sale of our own stock, or our commission on a supplier's goods. */
    private function bookSale(Order $order): void
    {
        Hq::books(function () use ($order) {
            $id = fn (string $code) => $this->ledger->account($code)->id;
            $contact = Contact::firstOrCreate(['name' => $order->farm->name.' (#'.$order->farm_id.')'], ['kind' => 'customer', 'email' => $order->user?->email]);
            $invoice = Invoice::create(['direction' => 'sale', 'number' => $order->number, 'contact_id' => $contact->id, 'date' => today(), 'due_on' => today()]);
            foreach ($order->lines as $l) {
                if ($l->fulfilment === 'own') {
                    $invoice->lines()->create(['description' => $l->name, 'quantity' => $l->quantity, 'unit_price' => $l->unit_price, 'tax_rate' => $l->tax_rate, 'account_id' => $id('4510'), 'item_id' => $l->product?->item_id]);

                    continue;
                }
                $invoice->lines()->create(['description' => "Held for supplier: {$l->name}", 'quantity' => 1, 'unit_price' => round($l->net + $l->tax - $l->commission, 2), 'account_id' => $id('2320')]);
                $invoice->lines()->create(['description' => "Commission: {$l->name}", 'quantity' => 1, 'unit_price' => $l->commission, 'account_id' => $id('4520')]);
                if ($l->product?->supplier_stock !== null) {
                    $l->product->decrement('supplier_stock', min($l->quantity, $l->product->supplier_stock));
                }
            }
            $this->ledger->postInvoice($invoice);
            $this->ledger->pay($invoice, today()->toDateString(), $order->total, $id('2310'), 1, 'Paid with the order');
            $order->update(['hq_invoice_id' => $invoice->id]);
        });
    }

    /** In the farm's books: a paid bill, with the goods in stock and withdrawal days filled in. */
    private function receive(Order $order): void
    {
        $sub = $order->farm->subscription;
        if ($order->farm_invoice_id || ! $sub?->allows('store.books')) {
            return;
        }
        Hq::as($order->farm, function () use ($order) {
            $contact = Contact::firstOrCreate(['name' => config('farm.brand').' Store'], ['kind' => 'supplier']);
            $bill = Invoice::create(['direction' => 'purchase', 'number' => $order->number, 'contact_id' => $contact->id, 'date' => today(), 'due_on' => today(), 'notes' => 'From the online store']);
            foreach ($order->lines as $l) {
                $p = $l->product;
                $asset = $p && in_array($p->category, ['equipment', 'device'], true);
                $quantity = $l->quantity * ($p && ! $asset ? $p->pack_size : 1);
                $item = null;
                if ($p && ! $asset) {
                    $item = Item::where('product_id', $p->id)->first() ?? Item::where('name', $p->name)->where('unit', $p->pack_unit)->first() ?? Item::create(['name' => $p->name, 'unit' => $p->pack_unit, 'category' => $p->category]);
                    $item->update(['product_id' => $p->id, 'active_ingredient' => $p->active_ingredient, 'withdrawal_days' => $p->withdrawal_days, 'milk_egg_withdrawal_days' => $p->milk_egg_withdrawal_days]);
                }
                if ($asset) {
                    Models\FixedAsset::create(['name' => $p->name, 'acquired_on' => today(), 'cost' => $l->net, 'salvage_value' => 0, 'life_months' => 60]);
                }
                $bill->lines()->create(['description' => $l->name, 'quantity' => $quantity, 'unit_price' => $l->net / $quantity, 'tax_rate' => $l->tax_rate, 'account_id' => $this->ledger->account($asset ? '1500' : config('farm.item_expense.'.($p->category ?? 'other'), '6020'))->id, 'item_id' => $item?->id]);
            }
            $this->ledger->postInvoice($bill);
            $bill->refresh();
            $this->ledger->pay($bill, today()->toDateString(), $bill->total, $this->ledger->account($order->paid_from)->id, 1, "Store order {$order->number}");
            $order->update(['farm_invoice_id' => $bill->id]);
        });
    }

    /** Buys stock for a product we sell ourselves, through a normal bill in our books. */
    public function restock(Product $p, float $packs, float $unitCost, ?string $supplierName): void
    {
        DB::transaction(fn () => Hq::books(function () use ($p, $packs, $unitCost, $supplierName) {
            $item = Item::find($p->item_id) ?? Item::create(['name' => "{$p->sku} {$p->name}", 'unit' => 'pack', 'category' => $p->category === 'device' || $p->category === 'equipment' ? 'other' : $p->category]);
            $p->update(['item_id' => $item->id]);
            $contact = Contact::firstOrCreate(['name' => $supplierName ?: ($p->supplier->name ?? 'Opening stock')], ['kind' => 'supplier', 'terms_days' => 30]);
            $bill = Invoice::create(['direction' => 'purchase', 'number' => 'ST-'.str_pad((string) ((int) Invoice::max('id') + 1), 6, '0', STR_PAD_LEFT), 'contact_id' => $contact->id, 'date' => today(), 'due_on' => today()->addDays($contact->terms_days ?? 30)]);
            $bill->lines()->create(['description' => $p->name, 'quantity' => $packs, 'unit_price' => $unitCost, 'account_id' => $this->ledger->account('1200')->id, 'item_id' => $item->id]);
            $this->ledger->postInvoice($bill);
        }));
    }

    public function payout(Models\Supplier $s, float $amount, string $date, ?string $reference): void
    {
        DB::transaction(function () use ($s, $amount, $date, $reference) {
            $s = Models\Supplier::lockForUpdate()->findOrFail($s->id);
            if ($amount > $s->owed()) {
                throw ValidationException::withMessages(['amount' => 'You owe this supplier '.money($s->owed()).'.']);
            }
            $pay = $s->payouts()->create(compact('amount', 'date', 'reference'));
            Hq::books(fn () => $this->ledger->post($date, "Paid {$s->name} for store orders", [['account' => '2320', 'debit' => $amount], ['account' => '1010', 'credit' => $amount]], $pay));
        });
    }

    /** Store products that match a feeding plan's shopping list, in whole packs. */
    public function forPlan(array $plan): Collection
    {
        $keys = array_keys(array_filter($plan['buy'], fn ($b) => ! $b['grazed'] && $b['kg'] > 0));

        return Product::onSale()->with('supplier')->whereIn('feed_key', $keys)->orderBy('price')->get()->unique('feed_key')
            ->map(fn ($p) => (object) ['product' => $p, 'need' => $plan['buy'][$p->feed_key]['kg'], 'packs' => (int) ceil($plan['buy'][$p->feed_key]['kg'] / max(.001, $p->pack_size))])->values();
    }

    /** Matches the Doctor's advice by active ingredient only. Partner fees never affect this order. */
    public function forTreatments(array $treatments): Collection
    {
        $names = collect($treatments)->pluck('active_ingredient')->flatMap(fn ($a) => preg_split('/[,\/+]| or | and /i', (string) $a))->map(fn ($a) => trim(strtolower($a)))->filter(fn ($a) => strlen($a) > 3)->unique();
        if ($names->isEmpty()) {
            return collect();
        }

        return Product::onSale()->whereNotNull('active_ingredient')->where(fn ($q) => $names->each(fn ($n) => $q->orWhere('active_ingredient', 'like', '%'.addcslashes($n, '%_\\').'%')))->orderBy('price')->take(6)->get();
    }

    /** Unpaid orders hold stock, so they lapse after three days. */
    public function lapse(): void
    {
        foreach (Order::where('status', 'placed')->where('created_at', '<', now()->subDays(3))->get() as $o) {
            if (! $o->charges()->where('status', 'review')->exists()) {
                $this->advance($o, 'cancelled');
            }
        }
    }
}
