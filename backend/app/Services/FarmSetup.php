<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Farm;
use App\Models\User;
use App\Support\CurrentFarm;
use Illuminate\Support\Facades\DB;

class FarmSetup
{
    /** Creates a farm with its owner and a full chart of accounts. */
    public function create(User $owner, array $data): Farm
    {
        return DB::transaction(function () use ($owner, $data) {
            $farm = Farm::create($data);
            $farm->users()->attach($owner->id, ['role' => 'owner']);
            app(CurrentFarm::class)->set($farm);
            foreach (config('farm.chart_of_accounts') as $code => [$name, $type, $group]) {
                Account::create(['code' => (string) $code, 'name' => $name, 'type' => $type, 'group' => $group]);
            }

            return $farm;
        });
    }
}
