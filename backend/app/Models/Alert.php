<?php

namespace App\Models;

class Alert extends FarmModel
{
    protected static function booted(): void
    {
        static::created(fn (self $a) => \App\Services\Updates::alert($a));
    }

    protected $casts = ['resolved_at' => 'datetime'];

    public function rule()
    {
        return $this->belongsTo(AlertRule::class, 'alert_rule_id');
    }

    public function cycle()
    {
        return $this->belongsTo(Cycle::class);
    }
}
