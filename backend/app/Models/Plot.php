<?php

namespace App\Models;

class Plot extends FarmModel
{
    protected $casts = ['hectares' => 'float', 'latitude' => 'float', 'longitude' => 'float'];

    public function cycles()
    {
        return $this->hasMany(Cycle::class);
    }
}
