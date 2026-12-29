<?php

namespace App\Models;

class AlertRule extends FarmModel
{
    protected $casts = ['threshold' => 'float', 'active' => 'boolean'];

    public function device()
    {
        return $this->belongsTo(Device::class);
    }
}
