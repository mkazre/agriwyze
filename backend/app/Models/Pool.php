<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Pool extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['goal' => 'float', 'own' => 'float', 'price' => 'float', 'alone' => 'float', 'cost' => 'float', 'latitude' => 'float', 'longitude' => 'float', 'closes_on' => 'date', 'on_day' => 'date'];

    public function farm()
    {
        return $this->belongsTo(Farm::class);
    }

    public function joins()
    {
        return $this->hasMany(PoolJoin::class);
    }

    public function notes()
    {
        return $this->hasMany(PoolNote::class);
    }

    public function taken(): float
    {
        return $this->own + (float) $this->joins->sum('quantity');
    }

    public function percent(): int
    {
        return $this->goal > 0 ? (int) min(100, floor($this->taken() / $this->goal * 100)) : 0;
    }

    /** What a part costs. A trip is shared by what each one loads, so it gets cheaper as others join. */
    public function pays(float $quantity): float
    {
        return round($this->kind === 'buy' ? $quantity * $this->price : $this->cost * $quantity / max($this->taken(), .01), 2);
    }

    public function part(?int $farm): ?PoolJoin
    {
        return $this->joins->firstWhere('farm_id', $farm);
    }

    public function path(): string
    {
        return '/admin/'.($this->kind === 'buy' ? 'group-buying' : 'trips')."/{$this->id}";
    }
}
