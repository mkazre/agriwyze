<?php

namespace App\Support;

use App\Models\Farm;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Holds the farm (tenant) and the user's role for this request or job. */
class CurrentFarm
{
    public ?Farm $farm = null;

    public string $role = 'owner';

    /** What this farm remembers about each person: how much they see, and the tools they have opened. */
    private array $members = [];

    public function set(?Farm $farm, string $role = 'owner'): void
    {
        $this->members = [];
        $this->farm = $farm;
        $this->role = $role;
    }

    public function id(): ?int
    {
        return $this->farm?->id;
    }

    public function member(User $u): ?object
    {
        if (! $this->farm || ! $u->id) {
            return null;
        }

        return array_key_exists($u->id, $this->members) ? $this->members[$u->id]
            : $this->members[$u->id] = DB::table('farm_user')->where(['farm_id' => $this->farm->id, 'user_id' => $u->id])->first(['level', 'journey']);
    }

    /** Kept with this farm only. Our own staff, who may have no farm open, keep it with themselves. */
    public function remember(User $u, array $what): void
    {
        if (! $this->member($u)) {
            $u->forceFill($what)->save();

            return;
        }
        DB::table('farm_user')->where(['farm_id' => $this->farm->id, 'user_id' => $u->id])->update(array_map(fn ($v) => is_array($v) ? json_encode($v) : $v, $what));
        unset($this->members[$u->id]);
    }

    public function allows(string $area): bool
    {
        // Some sections have a master switch in the customer's package.
        if (in_array($area, ['finance', 'doctor', 'devices', 'market'], true) && $this->farm && ! app(Access::class)->has($area)) {
            return false;
        }
        $areas = config("farm.roles.{$this->role}", []);

        return in_array('*', $areas, true) || in_array($area, $areas, true);
    }

    /** Validation rule: the id must belong to the current farm. */
    public static function owns(string $model): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($model) {
            if ($value !== null && ! $model::whereKey($value)->exists()) {
                $fail('That '.str_replace('_id', '', $attribute).' was not found on this farm.');
            }
        };
    }
}
