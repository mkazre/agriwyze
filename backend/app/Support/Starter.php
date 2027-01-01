<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/** The first four packages. Prices are placeholders: change them in the super admin panel. */
class Starter
{
    public static function packages(): void
    {
        $all = array_values(array_diff(Catalog::keys(), ['courses']));
        $limits = array_keys(Catalog::limits());
        $pick = fn (string ...$p) => array_values(array_filter($all, fn ($k) => \Illuminate\Support\Str::is($p, $k)));
        $home = $pick('batches', 'health', 'insights*', 'builder*', 'records', 'feeding*', 'season*', 'm.reminders', 'm.tasks', 'm.harvests', 'm.treatments', 'm.plots', 'm.animals', 'm.animal-events', 'doctor', 'community*', 'store*', 'mobile', 'tool*', 'farm.*', 'finance', 'finance.cash', 'report.profit-and-loss', 'role.owner', 'role.worker', 'team', 'dip-plan', 'help.chat');
        $grow = array_values(array_unique([...$home, ...$pick('m.*', 'stock*', 'recipes.mix', 'ration', 'sales', 'purchases', 'advisor*', 'report.*', 'export', 'passport', 'doctor.review', 'role.*', 'credit-notes', 'forecast', 'reconcile')]));
        $grow = array_values(array_diff($grow, ['m.alert-rules', 'm.exchange-rates', 'report.trial-balance', 'report.general-ledger', 'm.accounts']));
        $rows = [
            ['Home', 'Feed the family well', 3, 30, 0, $home, ['users' => 2, 'batches' => 3, 'batch_size' => 200, 'hectares' => 5, 'scans' => 5, 'questions' => 0, 'insight_reports' => 2, 'help_questions' => 20, 'ai_tokens' => 200000, 'storage_mb' => 100, 'sales' => 0, 'purchases' => 0, 'devices' => 0, 'm.animals' => 30]],
            ['Grower', 'Sell with confidence', 12, 120, 1, $grow, ['users' => 5, 'batches' => 10, 'batch_size' => 3000, 'hectares' => 50, 'scans' => 40, 'questions' => 40, 'insight_reports' => 8, 'help_questions' => 200, 'ai_tokens' => 1000000, 'storage_mb' => 1000, 'sales' => 60, 'purchases' => 60, 'devices' => 0, 'm.animals' => 300, 'store_discount' => 3]],
            ['Commercial', 'Run a serious operation', 39, 390, 2, $all, ['users' => 25, 'batches' => 60, 'batch_size' => 50000, 'hectares' => 1000, 'scans' => 300, 'questions' => 300, 'insight_reports' => 40, 'ai_tokens' => 6000000, 'storage_mb' => 10000, 'devices' => 40, 'store_discount' => 5]],
            ['Enterprise', 'Every tool, no limits', 99, 990, 3, $all, ['store_discount' => 8]],
        ];
        foreach ($rows as [$name, $tag, $m, $y, $sort, $features, $set]) {
            DB::table('packages')->insertOrIgnore([
                'name' => $name, 'slug' => strtolower($name), 'tagline' => $tag, 'price_month' => $m, 'price_year' => $y, 'sort' => $sort, 'highlight' => $name === 'Grower', 'everything' => $name === 'Enterprise',
                'features' => json_encode($features), 'limits' => json_encode(array_replace(array_fill_keys($limits, null), ['store_discount' => 0], $set)), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }
}
