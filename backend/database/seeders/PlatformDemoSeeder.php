<?php

namespace Database\Seeders;

use App\Models\Farm;
use App\Models\PlatformSetting;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Billing;
use App\Services\Store;
use App\Support\Hq;
use Illuminate\Database\Seeder;

/** A made-up administrator, suppliers and store goods for trying things out. Never run in production. */
class PlatformDemoSeeder extends Seeder
{
    public function run(Store $store, Billing $billing): void
    {
        if (app()->isProduction() || User::where('email', 'admin@farm.test')->exists()) {
            $this->command?->warn('Platform demo skipped.');

            return;
        }
        $admin = User::create(['name' => 'Platform Admin', 'email' => 'admin@farm.test', 'password' => 'agriwyze-admin-2026']);
        $admin->forceFill(['is_super' => true, 'level' => 3, 'email_verified_at' => now()])->save();
        Hq::farm()->users()->syncWithoutDetaching([$admin->id => ['role' => 'owner']]);
        PlatformSetting::get('pay_details') ?: PlatformSetting::put('pay_details', "Example only, not a real account:\nBank: Example Bank, account 000000\nEcoCash merchant: 000000");

        $mill = Supplier::create(['name' => 'Example Millers', 'commission_percent' => 8, 'member_discount' => 6, 'partner_fee' => 60, 'partner_interval' => 'month', 'active' => true]);
        $vet = Supplier::create(['name' => 'Example Vet Supplies', 'commission_percent' => 12, 'member_discount' => 0, 'partner_fee' => 0, 'partner_interval' => 'month', 'licence' => 'EXAMPLE-ONLY', 'active' => true]);
        $billing->settle($billing->charge('partner', 60, "Preferred partner, one month: {$mill->name}", ['supplier_id' => $mill->id, 'interval' => 'month']), 'manual', 'DEMO');
        $p = fn ($sku, $name, $cat, $size, $unit, $price, $more = []) => Product::create($more + ['sku' => $sku, 'name' => $name, 'category' => $cat, 'pack_size' => $size, 'pack_unit' => $unit, 'price' => $price, 'fulfilment' => 'own', 'active' => true, 'description' => 'Example product for trying the store.']);
        $theirs = fn ($s) => ['fulfilment' => 'supplier', 'supplier_id' => $s->id, 'brand' => $s->name];
        $p('FD-DAIRY', 'Dairy meal 16%', 'feed', 50, 'kg', 24, $theirs($mill) + ['feed_key' => 'dairy_meal', 'species' => 'Dairy cattle']);
        $p('FD-LICK', 'Mineral lick for cattle', 'feed', 25, 'kg', 14, $theirs($mill) + ['feed_key' => 'mineral', 'species' => 'Cattle']);
        $p('MD-DIP', 'Cattle dip, amitraz 12.5%', 'medicine', 1, 'litre', 19, $theirs($vet) + ['active_ingredient' => 'amitraz', 'species' => 'Cattle']);
        $p('MD-WORM', 'Goat and sheep dewormer', 'medicine', 500, 'ml', 11, $theirs($vet) + ['active_ingredient' => 'levamisole', 'species' => 'Goats, sheep']);
        $own = [];
        foreach ([['AW-THERM', 'Bluetooth thermometer', 'device', 1, 'unit', 16, 9], ['AW-SCALE', 'Hanging scale, 50 kg', 'equipment', 1, 'unit', 28, 15], ['AW-DRINK', 'Poultry drinker, 6 litres', 'equipment', 1, 'unit', 6, 3.2], ['SD-MAIZE', 'Hybrid maize seed', 'seed', 10, 'kg', 32, 24]] as [$sku, $name, $cat, $size, $unit, $price, $cost]) {
            $x = $p($sku, $name, $cat, $size, $unit, $price, str_starts_with($sku, 'AW') ? ['brand' => config('farm.brand'), 'white_label' => true] : []);
            $store->restock($x, 40, $cost, 'Example importer');
            $own[] = $x;
        }
        if ($farm = Farm::where('kind', 'farm')->first()) {
            $t = Ticket::create(['farm_id' => $farm->id, 'user_id' => $farm->users()->first()->id, 'subject' => 'Which scale should I buy for goats?', 'status' => 'answered', 'unread' => true]);
            $t->messages()->create(['user_id' => $t->user_id, 'body' => 'I have 40 goats, the biggest about 45 kg. Which scale should I buy?']);
            $t->messages()->create(['user_id' => $admin->id, 'staff' => true, 'body' => 'The hanging scale in the store goes up to 50 kg, so it fits. Hang it from a strong branch and use a sling under the belly.']);
        }
    }
}
