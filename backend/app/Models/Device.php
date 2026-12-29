<?php

namespace App\Models;

class Device extends FarmModel
{
    protected $casts = ['last_seen_at' => 'datetime', 'active' => 'boolean', 'battery' => 'float'];

    public function readings()
    {
        return $this->hasMany(Reading::class);
    }

    public function rules()
    {
        return $this->hasMany(AlertRule::class);
    }

    public function cycle()
    {
        return $this->belongsTo(Cycle::class);
    }

    public function plot()
    {
        return $this->belongsTo(Plot::class);
    }
}
