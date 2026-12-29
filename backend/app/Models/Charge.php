<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One amount someone owes us: a subscription period, a store order or a supplier's partner fee. */
class Charge extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['net' => 'float', 'tax' => 'float', 'amount' => 'float', 'paid_at' => 'datetime'];

    protected static function booted(): void
    {
        static::creating(fn (self $c) => $c->reference ??= 'AW-'.strtoupper(\Illuminate\Support\Str::random(10)));
    }

    public function farm()
    {
        return $this->belongsTo(Farm::class);
    }

    public function package()
    {
        return $this->belongsTo(Package::class);
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
