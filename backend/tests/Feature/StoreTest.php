<?php

namespace Tests\Feature;

use App\Models;
use App\Models\Account;
use App\Models\Charge;
use App\Models\JournalLine;
use App\Models\Order;
use App\Models\Product;
use App\Models\Supplier;
use App\Services\Billing;
use App\Services\Store;
use App\Support\Hq;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StoreTest extends TestCase
{
    private function balance(string $code): float
    {
        return round((float) JournalLine::where('account_id', Account::where('code', $code)->value('id'))->selectRaw('COALESCE(SUM(debit - credit), 0) AS b')->value('b'), 2);
    }

    private function product(array $more = []): Product
    {
        return Product::create($more + ['sku' => uniqid(), 'name' => 'Grower mash', 'category' => 'feed', 'pack_size' => 50, 'pack_unit' => 'kg', 'price' => 30, 'fulfilment' => 'own', 'active' => true]);
    }

    public function test_an_order_lands_in_both_sets_of_books_and_in_the_farms_stock(): void
    {
        [$user, $farm] = $this->farm();
        $supplier = Supplier::create(['name' => 'VetCo', 'commission_percent' => 10, 'member_discount' => 0, 'partner_fee' => 0, 'partner_interval' => 'month', 'active' => true]);
        $farm->subscription->update(['limits' => ['store_discount' => 0]]);
        app(\App\Support\Access::class)->forget();
        $feed = $this->product();
        $drug = $this->product(['name' => 'Dewormer', 'category' => 'medicine', 'pack_size' => 100, 'pack_unit' => 'ml', 'price' => 20, 'fulfilment' => 'supplier', 'supplier_id' => $supplier->id, 'withdrawal_days' => 14, 'active_ingredient' => 'levamisole']);
        app(Store::class)->restock($feed, 5, 20, 'Miller');
        $this->assertSame(5, $feed->fresh()->available());
        $this->actingAs($user)->post('/admin/store/cart', ['product' => $feed->id, 'quantity' => 6])->assertSessionHasErrors('quantity');
        $this->post('/admin/store/cart', ['product' => $feed->id, 'quantity' => 2])->assertSessionHasNoErrors();
        $this->post('/admin/store/cart', ['product' => $drug->id, 'quantity' => 1])->assertSessionHasNoErrors();
        foreach (['', '/cart', "/p/{$feed->id}", '/orders'] as $p) {
            $this->get("/admin/store$p")->assertOk();
        }
        $this->post('/admin/store/checkout', ['contact_name' => 'Ann', 'phone' => '077', 'address' => 'Plot 1'])->assertRedirect()->assertSessionHasNoErrors();
        $o = Order::firstOrFail();
        $this->assertSame(3, $feed->fresh()->available(), 'Packs in an open order are held.');
        app(Billing::class)->settle(Charge::firstOrFail(), 'manual');
        $s = app(Store::class);
        $s->advance($o->fresh(), 'shipped', 'Bus 12');
        $total = $o->fresh()->total;
        Hq::books(function () {
            $this->assertSame(0.0, $this->balance('2310'), 'The deposit is used up.');
            $this->assertSame(-60.0, $this->balance('4510'));
            $this->assertSame(-2.0, $this->balance('4520'), 'Only our commission is income.');
            $this->assertSame(-18.0, $this->balance('2320'));
        });
        $this->assertSame(18.0, $supplier->owed());
        $s->payout($supplier, 18, today()->toDateString(), 'T1');
        $this->assertSame(0.0, $supplier->fresh()->owed());
        $this->get("/admin/store/orders/{$o->number}")->assertOk();
        $this->post("/admin/store/orders/{$o->number}/received")->assertSessionHasNoErrors();
        $this->use($farm);
        $this->assertSame(100.0, (float) Models\Item::where('product_id', $feed->id)->value('on_hand'));
        $med = Models\Item::where('product_id', $drug->id)->first();
        $this->assertSame([14, 'levamisole'], [(int) $med->withdrawal_days, $med->active_ingredient]);
        $this->assertSame(-$total, $this->balance('1010'));
        $this->assertSame(0.0, round((float) JournalLine::sum('debit') - (float) JournalLine::sum('credit'), 2));
        // The medicine's own waiting time cannot be shortened by hand.
        $this->post('/admin/cycles', ['enterprise' => 'goats', 'name' => 'G', 'quantity' => 5, 'started_on' => today()->toDateString()]);
        $this->use($farm);
        $this->post('/admin/m/treatments', ['cycle_id' => Models\Cycle::first()->id, 'date' => today()->toDateString(), 'kind' => 'medicine', 'product' => 'Dewormer', 'withdrawal_days' => 0, 'milk_egg_withdrawal_days' => 0, 'item_id' => $med->id, 'item_quantity' => 10])->assertSessionHasNoErrors();
        $this->use($farm);
        $this->assertSame(14, (int) Models\Treatment::first()->withdrawal_days);
        $this->assertSame(90.0, (float) $med->fresh()->on_hand);
    }

    public function test_prescription_must_be_approved_and_cancelling_refunds(): void
    {
        Storage::fake();
        [$user] = $this->farm();
        $drug = $this->product(['name' => 'Antibiotic', 'category' => 'medicine', 'prescription' => true]);
        app(Store::class)->restock($drug, 3, 5, null);
        $this->actingAs($user)->post('/admin/store/cart', ['product' => $drug->id, 'quantity' => 1]);
        $to = ['contact_name' => 'Ann', 'phone' => '077', 'address' => 'Plot 1'];
        $this->post('/admin/store/checkout', $to)->assertSessionHasErrors('prescription');
        $this->post('/admin/store/checkout', $to + ['prescription' => UploadedFile::fake()->image('p.jpg')])->assertSessionHasNoErrors();
        $o = Order::firstOrFail();
        app(Billing::class)->settle(Charge::firstOrFail(), 'manual');
        try {
            app(Store::class)->advance($o->fresh(), 'shipped');
            $this->fail('Sent without a check.');
        } catch (\Illuminate\Validation\ValidationException) {
        }
        app(Store::class)->advance($o->fresh(), 'cancelled');
        $this->assertSame('refunded', Charge::first()->status);
        Hq::books(fn () => $this->assertSame([0.0, 0.0], [$this->balance('2310'), $this->balance('1010')]));
        $this->assertSame(3, $drug->fresh()->available());
    }

    public function test_paid_partners_come_first_give_their_discount_and_never_lead_the_doctors_list(): void
    {
        [$user, $farm] = $this->farm();
        $farm->subscription->update(['limits' => ['store_discount' => 5]]);
        $partner = Supplier::create(['name' => 'Partner', 'member_discount' => 20, 'partner_fee' => 50, 'partner_interval' => 'month', 'active' => true, 'commission_percent' => 0]);
        $cheap = $this->product(['name' => 'A cheap one', 'price' => 10, 'fulfilment' => 'supplier', 'supplier_id' => Supplier::create(['name' => 'Other', 'active' => true])->id, 'active_ingredient' => 'amprolium']);
        $dear = $this->product(['name' => 'Z dear one', 'price' => 40, 'fulfilment' => 'supplier', 'supplier_id' => $partner->id, 'active_ingredient' => 'amprolium']);
        app(Billing::class)->settle(app(Billing::class)->charge('partner', 50, 'Partner', ['supplier_id' => $partner->id, 'interval' => 'month']), 'manual');
        $this->use($farm);
        app(\App\Support\Access::class)->forget();
        $s = app(Store::class);
        $this->assertSame([$dear->id, $cheap->id], $s->browse(null, null)->pluck('id')->all());
        $this->assertSame(32.0, $s->price($dear->fresh()));
        $this->assertSame(9.5, $s->price($cheap->fresh()));
        $this->assertSame($cheap->id, $s->forTreatments([['active_ingredient' => 'Amprolium']])->first()->id);
        $this->get('/store')->assertOk()->assertSee('Paid partner');
    }

    public function test_one_farm_never_sees_anothers_orders(): void
    {
        [, $a] = $this->farm('a@example.test');
        [$ben] = $this->farm('b@example.test');
        Order::create(['number' => 'SX', 'farm_id' => $a->id, 'contact_name' => 'A', 'phone' => '1', 'address' => 'x', 'subtotal' => 1, 'total' => 1]);
        $this->actingAs($ben)->get('/admin/store/orders/SX')->assertNotFound();
        $this->get('/admin/store/orders')->assertOk()->assertDontSee('SX');
    }
}
