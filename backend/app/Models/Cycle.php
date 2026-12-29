<?php

namespace App\Models;

class Cycle extends FarmModel
{
    protected $casts = ['started_on' => 'date', 'expected_end_on' => 'date', 'ended_on' => 'date', 'hectares' => 'float', 'target_yield' => 'float', 'target_price' => 'float', 'passport_public' => 'boolean', 'feed_plan' => 'array'];

    public function plot()
    {
        return $this->belongsTo(Plot::class);
    }

    public function dailyRecords()
    {
        return $this->hasMany(DailyRecord::class);
    }

    public function harvests()
    {
        return $this->hasMany(Harvest::class);
    }

    public function treatments()
    {
        return $this->hasMany(Treatment::class);
    }

    public function tasks()
    {
        return $this->hasMany(Task::class);
    }

    public function budgets()
    {
        return $this->hasMany(Budget::class);
    }

    public function animals()
    {
        return $this->hasMany(Animal::class);
    }

    public function journalLines()
    {
        return $this->hasMany(JournalLine::class);
    }

    public function devices()
    {
        return $this->hasMany(Device::class);
    }

    protected static function booted(): void
    {
        static::creating(fn (Cycle $c) => $c->passport_code ??= strtoupper(\Illuminate\Support\Str::random(12)));
    }

    /** The catalogue definition for this enterprise. */
    public function definition(): array
    {
        return config("enterprises.types.{$this->enterprise}") ?? [];
    }
}
