<?php

namespace App\Models;

class Alert extends FarmModel
{
    protected static function booted(): void
    {
        static::created(function (self $a) {
            \App\Services\Updates::alert($a);
            if (app(\App\Support\Access::class)->has('notify') && $a->farm) {
                \App\Services\Notify::farm($a->farm, null, 'warnings', $a->title, $a->body, $a->cycle_id ? "/admin/cycles/{$a->cycle_id}" : '/admin', $a->level === 'critical');
            }
        });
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
