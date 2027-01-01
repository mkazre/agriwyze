<?php

namespace App\Support;

use App\Models\Account;
use App\Models\Farm;
use Closure;
use Illuminate\Support\Facades\DB;

/** Our own company's books. They use the same ledger as a farm's, in a farm record of kind "platform". */
class Hq
{
    /** Accounts a platform needs on top of the usual chart. */
    public const ACCOUNTS = [
        '1030' => ['Online payments to receive', 'asset', 'cash'],
        '2300' => ['Subscriptions paid ahead', 'liability', 'other'],
        '2310' => ['Customer deposits', 'liability', 'other'],
        '2320' => ['Owed to store suppliers', 'liability', 'payable'],
        '4500' => ['Subscription income', 'income', 'sales'],
        '4510' => ['Store sales', 'income', 'sales'],
        '4520' => ['Store commission', 'income', 'sales'],
        '4530' => ['Supplier partner fees', 'income', 'sales'],
        '4540' => ['Courses sold', 'income', 'sales'],
    ];

    public static function farm(): Farm
    {
        return Farm::where('kind', 'platform')->first() ?? DB::transaction(function () {
            $farm = Farm::create(['name' => config('farm.brand').' HQ', 'kind' => 'platform', 'subdomain' => 'hq', 'onboarded_at' => now()]);
            self::as($farm, function () {
                foreach (config('farm.chart_of_accounts') + self::ACCOUNTS as $code => [$name, $type, $group]) {
                    Account::create(['code' => (string) $code, 'name' => $name, 'type' => $type, 'group' => $group]);
                }
            });

            return $farm;
        });
    }

    /** Lets one of our own team open the company books, and gives them. */
    public static function join(\App\Models\User $user): Farm
    {
        $hq = self::farm();
        $hq->users()->syncWithoutDetaching([$user->id => ['role' => 'owner']]);

        return $hq;
    }

    /** Runs work inside our own books, then returns to whichever farm was open. */
    public static function books(Closure $work): mixed
    {
        return self::as(self::farm(), $work);
    }

    public static function as(Farm $farm, Closure $work): mixed
    {
        $at = app(CurrentFarm::class);
        [$before, $role] = [$at->farm, $at->role];
        $at->set($farm);
        try {
            return app(Access::class)->without($work);
        } finally {
            $at->set($before, $role);
        }
    }
}
