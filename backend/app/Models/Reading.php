<?php

namespace App\Models;

class Reading extends FarmModel
{
    protected $casts = ['value' => 'float', 'recorded_at' => 'datetime'];

    public function device()
    {
        return $this->belongsTo(Device::class);
    }
}
