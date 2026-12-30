<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Farm;
use App\Models\User;
use App\Models\Package;
use App\Support\Access;
use App\Support\CurrentFarm;
use App\Support\Instance;
use Illuminate\Support\Facades\DB;

class FarmSetup
{
    /** Creates a farm with its owner and a full chart of accounts. */
    public function create(User $owner, array $data, ?Package $package = null): Farm
    {
        return DB::transaction(function () use ($owner, $data, $package) {
            $farm = Farm::create($data + ['subdomain' => Instance::freeName($data['name'])]);
            $farm->users()->attach($owner->id, ['role' => 'owner', 'level' => isset($data['experience']) ? ($data['experience'] === 'experienced' ? 3 : 1) : ($owner->getRawOriginal('level') ?? 1)]);
            app(CurrentFarm::class)->set($farm);
            app(Billing::class)->trial($farm, $package);
            app(Access::class)->without(function () {
            foreach (config('farm.chart_of_accounts') as $code => [$name, $type, $group]) {
                Account::create(['code' => (string) $code, 'name' => $name, 'type' => $type, 'group' => $group]);
            }
            });

            return $farm;
        });
    }
}
