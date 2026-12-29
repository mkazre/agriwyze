<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Subscription extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['features' => 'array', 'limits' => 'array', 'price' => 'float', 'trial_ends_at' => 'datetime', 'period_start' => 'datetime', 'period_end' => 'datetime', 'suspended_at' => 'datetime', 'free' => 'boolean', 'cancelled' => 'boolean'];

    public function farm()
    {
        return $this->belongsTo(Farm::class);
    }

    public function package()
    {
        return $this->belongsTo(Package::class);
    }

    public function nextPackage()
    {
        return $this->belongsTo(Package::class, 'next_package_id');
    }

    public function state(): string
    {
        return match (true) {
            $this->suspended_at !== null => 'suspended',
            $this->free => 'active',
            $this->period_end?->isFuture() ?? false => 'active',
            $this->trial_ends_at?->isFuture() ?? false => 'trial',
            // Days of grace follow a paid period, never a trial or a cancelled plan.
            $this->period_end !== null && ! $this->cancelled && $this->period_end->copy()->addDays($this->package->grace_days)->isFuture() => 'grace',
            default => 'ended',
        };
    }

    public function endsAt(): ?\Illuminate\Support\Carbon
    {
        return $this->free ? null : ($this->period_end ?? $this->trial_ends_at);
    }

    public function allows(string $key): bool
    {
        return $this->features[$key] ?? $this->package->includes($key);
    }

    public function limit(string $key): ?int
    {
        foreach ([$this->limits ?? [], $this->package->limits ?? []] as $set) {
            if (array_key_exists($key, $set)) {
                return $set[$key] === null ? null : (int) $set[$key];
            }
        }

        // A limit added after this package was last saved.
        return $this->package->everything ? null : 0;
    }
}
