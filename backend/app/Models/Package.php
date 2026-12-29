<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Package extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['features' => 'array', 'limits' => 'array', 'public' => 'boolean', 'highlight' => 'boolean', 'everything' => 'boolean', 'price_month' => 'float', 'price_year' => 'float'];

    public function subscriptions()
    {
        return $this->hasMany(Subscription::class);
    }

    public function includes(string $key): bool
    {
        return $this->everything || in_array($key, $this->features ?? [], true);
    }

    public function price(string $interval): float
    {
        return $interval === 'year' ? $this->price_year : $this->price_month;
    }
}
