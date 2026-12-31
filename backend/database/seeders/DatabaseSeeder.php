<?php

namespace Database\Seeders;

use App\Http\Controllers\AdminController;
use App\Models;
use App\Models\Account;
use App\Models\Cycle;
use App\Models\Item;
use App\Models\User;
use App\Services\CycleMetrics;
use App\Services\FarmSetup;
use App\Services\Ledger;
use App\Services\Stock;
use App\Services\Telemetry;
use Illuminate\Database\Seeder;

/** A demonstration farm. All names, prices and readings are made up. Never run in production. */
class DatabaseSeeder extends Seeder
{
    public function run(FarmSetup $setup, Ledger $ledger, Stock $stock, CycleMetrics $metrics, Telemetry $telemetry): void
    {
        if (app()->isProduction() || User::where('email', 'demo@farm.test')->exists()) {
            $this->command?->warn('Demo farm skipped.');

            return;
        }
        $user = User::create(['name' => 'Demo Farmer', 'email' => 'demo@farm.test', 'password' => 'demo-farm-2026']);
        $user->forceFill(['level' => 3, 'email_verified_at' => now()])->save();
        $setup->create($user, ['name' => 'Demo Farm', 'region' => 'Mashonaland East', 'hectares' => 12, 'onboarded_at' => now()], \App\Models\Package::where('slug', 'enterprise')->first());
        $id = fn (string $code) => Account::where('code', $code)->value('id');
        $day = fn (int $ago) => today()->subDays($ago)->toDateString();

        $ledger->cash('in', $day(150), $id('3000'), $id('1010'), 9000, 'Owner capital');
        $ledger->acquireAsset(['name' => 'Borehole pump', 'acquired_on' => $day(140), 'cost' => 1800, 'salvage_value' => 200, 'life_months' => 80], $id('1010'));
        $house = Models\Plot::create(['name' => 'Poultry house 1', 'kind' => 'house', 'capacity' => 600]);
        $block = Models\Plot::create(['name' => 'Block A', 'kind' => 'field', 'hectares' => 0.5, 'soil_type' => 'sandy_loam']);
        $supplier = Models\Contact::create(['name' => 'Example Feeds', 'kind' => 'supplier', 'terms_days' => 14]);
        $buyer = Models\Contact::create(['name' => 'Example Butchery', 'kind' => 'customer', 'terms_days' => 7]);
        $feed = Item::create(['name' => 'Broiler feed', 'category' => 'feed', 'unit' => 'kg', 'reorder_level' => 300]);
        $maize = Item::create(['name' => 'Maize', 'category' => 'feed', 'unit' => 'kg', 'reorder_level' => 200]);
        $soya = Item::create(['name' => 'Soya bean meal', 'category' => 'feed', 'unit' => 'kg', 'reorder_level' => 100]);
        $mash = Item::create(['name' => 'Home-mixed grower mash', 'category' => 'feed', 'unit' => 'kg']);
        $stock->move($maize, 'opening', 800, $day(100), 0.28);
        $stock->move($soya, 'opening', 250, $day(100), 0.6);
        $recipe = Models\Recipe::create(['name' => 'Free-range grower mash', 'kind' => 'feed', 'output_item_id' => $mash->id, 'yield_quantity' => 100, 'method' => "Weigh each ingredient.\nMix the smallest amounts first, then add the rest.\nBag, label with the date and keep dry.", 'safety' => 'Reject mouldy grain. Wear a dust mask.']);
        $recipe->ingredients()->createMany([['item_id' => $maize->id, 'quantity' => 72], ['item_id' => $soya->id, 'quantity' => 28]]);
        $stock->produce($recipe, 2, $day(60));

        $trade = function (string $direction, $contact, int $ago, array $lines, bool $paid = true) use ($ledger, $day, $id) {
            $n = Models\Invoice::count() + 1;
            $i = Models\Invoice::create(['direction' => $direction, 'number' => ($direction === 'sale' ? 'INV-' : 'BILL-').str_pad((string) $n, 5, '0', STR_PAD_LEFT), 'contact_id' => $contact->id, 'date' => $day($ago), 'due_on' => today()->subDays($ago)->addDays($contact->terms_days)]);
            $i->lines()->createMany($lines);
            $ledger->postInvoice($i);
            if ($paid) {
                $ledger->pay($i, $day($ago), $i->fresh()->total, $id('1010'));
            }
        };

        // Two finished or running broiler batches with believable growth.
        foreach ([[96, 500, 2.35, 'Batch 1'], [27, 550, 2.4, 'Batch 2']] as [$ago, $birds, $price, $name]) {
            $cycle = AdminController::startCycle(['enterprise' => 'broilers', 'name' => $name, 'started_on' => $day($ago), 'quantity' => $birds, 'plot_id' => $house->id, 'breed_variety' => 'Cobb 500', 'target_price' => $price], $metrics);
            $ledger->cash('out', $day($ago), $id('5010'), $id('1010'), $birds * 0.85, 'Day-old chicks', $cycle->id);
            $trade('purchase', $supplier, $ago, [['description' => 'Broiler feed', 'quantity' => 2100, 'unit_price' => 0.6, 'account_id' => $id('5000'), 'item_id' => $feed->id]]);
            $alive = $birds;
            $used = 0;
            for ($d = 1; $d <= min($ago, 40); $d++) {
                $dead = $d % 6 === 0 || $d < 3 ? 2 : 0;
                $alive -= $dead;
                $eaten = round($alive * (0.013 + $d * 0.0038), 1);
                $used += $eaten;
                Models\DailyRecord::create(['cycle_id' => $cycle->id, 'date' => $day($ago - $d), 'deaths' => $dead, 'feed_kg' => $eaten, 'water_l' => $eaten * 1.9, 'avg_weight_kg' => $d % 7 === 0 || $d === 40 ? round(0.042 + 0.00125 * $d ** 2 + 0.005 * $d, 2) : null, 'temp_min' => 22, 'temp_max' => 31]);
            }
            $stock->move($feed, 'use', -min(round($used, 1), $feed->fresh()->on_hand), $day(max(0, $ago - 40)), cycleId: $cycle->id);
            $ledger->cash('out', $day($ago), $id('5050'), $id('1010'), 48, 'Vaccines', $cycle->id);
            if ($name === 'Batch 1') {
                $trade('sale', $buyer, 54, [['description' => 'Live broilers (kg)', 'quantity' => round($alive * 2.2), 'unit_price' => $price, 'account_id' => $id('4010'), 'cycle_id' => $cycle->id]]);
                $cycle->update(['status' => 'closed', 'ended_on' => $day(54)]);
                $cycle->tasks()->update(['completed_at' => now()]);
            } else {
                $cycle->tasks()->whereDate('due_on', '<', today()->subDay())->update(['completed_at' => now()]);
                $current = $cycle;
            }
        }

        $tomato = AdminController::startCycle(['enterprise' => 'tomatoes', 'name' => 'Tomatoes Block A', 'started_on' => $day(92), 'hectares' => 0.5, 'plot_id' => $block->id, 'target_price' => 0.45], $metrics);
        $tomato->tasks()->whereDate('due_on', '<', today())->update(['completed_at' => now()]);
        foreach ([[92, '5020', 210, 'Seedlings'], [90, '5030', 340, 'Fertiliser'], [60, '5040', 120, 'Crop protection'], [30, '5070', 280, 'Picking and weeding']] as [$ago, $code, $amount, $memo]) {
            $ledger->cash('out', $day($ago), $id($code), $id('1010'), $amount, $memo, $tomato->id);
        }
        foreach ([[12, 1900, 140], [6, 2300, 90], [1, 2100, 60]] as [$ago, $kg, $loss]) {
            Models\Harvest::create(['cycle_id' => $tomato->id, 'date' => $day($ago), 'quantity_kg' => $kg, 'loss_kg' => $loss, 'loss_reason' => 'overripe']);
            $trade('sale', $buyer, $ago, [['description' => 'Tomatoes (kg)', 'quantity' => $kg, 'unit_price' => 0.45, 'account_id' => $id('4000'), 'cycle_id' => $tomato->id]], $ago > 1);
        }

        $herd = AdminController::startCycle(['enterprise' => 'beef', 'name' => 'Main herd', 'started_on' => $day(120), 'quantity' => 6, 'breed_variety' => 'Mashona cross'], $metrics);
        $herd->tasks()->whereDate('due_on', '<', today())->update(['completed_at' => now()]);
        foreach (range(1, 6) as $n) {
            $animal = Models\Animal::create(['tag' => sprintf('DF%03d', $n), 'rfid' => sprintf('716000000000%03d', $n), 'species' => 'cattle', 'breed' => 'Mashona cross', 'sex' => $n === 1 ? 'M' : 'F', 'born_on' => $day(900 + $n * 40), 'cycle_id' => $herd->id]);
            foreach ([[100, 300], [50, 318], [5, 336]] as [$ago, $kg]) {
                Models\AnimalEvent::create(['animal_id' => $animal->id, 'date' => $day($ago), 'type' => 'weight', 'value' => $kg + $n * 7]);
            }
        }

        $plans = app(\App\Services\FeedPlan::class);
        foreach ([$herd, $current] as $c) {
            $input = \App\Services\FeedPlan::forCycle($c);
            $plans->apply($c, $plans->make($c->enterprise, $input), $input);
        }
        Models\Community::ensureTopics();
        $forum = app(\App\Services\Forum::class);
        $post = $forum->post(Models\Community::where('slug', 'apples')->first(), $user, 'question', "Sample post: my young apple trees have pale leaves with green veins. What should I check first?");
        $forum->comment($post, $user, 'Sample comment: test the soil pH before you spray anything.');

        $probe = Models\Device::create(['name' => 'House 1 climate (sample data)', 'profile' => 'generic_json', 'cycle_id' => $current->id]);
        Models\AlertRule::create(['device_id' => $probe->id, 'metric' => 'ammonia', 'operator' => 'gt', 'threshold' => 20, 'cooldown_minutes' => 720, 'action' => 'Open vents and remove wet litter. Keep the heat steady.']);
        for ($h = 72; $h >= 0; $h -= 3) {
            $telemetry->store($probe, ['temperature' => round(27 + 4 * sin(($h - 6) / 24 * 2 * M_PI), 1), 'humidity' => round(62 + 8 * cos($h / 24 * 2 * M_PI), 1), 'ammonia' => $h === 0 ? 23.5 : round(12 + 4 * cos($h / 12), 1)], now()->subHours($h)->toIso8601String());
        }
        Models\MarketPrice::create(['product' => 'Tomatoes', 'market' => 'Mbare Musika (sample price)', 'date' => $day(1), 'price' => 0.6, 'transport_cost' => 0.07, 'expected_loss_percent' => 8]);
        $this->command?->info('Demo farm ready: demo@farm.test / demo-farm-2026');
        $this->call(PlatformDemoSeeder::class);
    }
}
