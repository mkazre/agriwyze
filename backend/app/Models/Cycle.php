<?php

namespace App\Models;

class Cycle extends FarmModel
{
    protected $casts = ['started_on' => 'date', 'expected_end_on' => 'date', 'ended_on' => 'date', 'hectares' => 'float', 'target_yield' => 'float', 'target_price' => 'float', 'passport_public' => 'boolean', 'feed_plan' => 'array', 'programme_at' => 'datetime'];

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

    public function programme()
    {
        return $this->hasMany(ProgrammeItem::class);
    }

    /** Day 0 of its life. Birds bought at 18 weeks were born 18 weeks before the batch started. */
    public function bornOn(): \Illuminate\Support\Carbon
    {
        return $this->started_on->copy()->subDays((int) $this->start_age);
    }

    public function age(?\Illuminate\Support\Carbon $on = null): int
    {
        return max(0, (int) $this->bornOn()->diffInDays($on ?? $this->ended_on ?? today(), false));
    }

    public function alive(): int
    {
        return max(0, $this->quantity - (int) $this->dailyRecords()->sum('deaths') - (int) $this->dailyRecords()->sum('culls'));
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
