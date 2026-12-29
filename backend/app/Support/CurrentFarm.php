<?php

namespace App\Support;

use App\Models\Farm;

/** Holds the farm (tenant) and the user's role for this request or job. */
class CurrentFarm
{
    public ?Farm $farm = null;

    public string $role = 'owner';

    public function set(?Farm $farm, string $role = 'owner'): void
    {
        $this->farm = $farm;
        $this->role = $role;
    }

    public function id(): ?int
    {
        return $this->farm?->id;
    }

    public function allows(string $area): bool
    {
        // Some sections have a master switch in the customer's package.
        if (in_array($area, ['finance', 'doctor', 'devices'], true) && $this->farm && ! app(Access::class)->has($area)) {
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
