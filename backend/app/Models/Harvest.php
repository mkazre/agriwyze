<?php

namespace App\Models;

class Harvest extends FarmModel
{
    protected $casts = ['date' => 'date', 'quantity_kg' => 'float', 'loss_kg' => 'float'];

    public function cycle()
    {
        return $this->belongsTo(Cycle::class);
    }
}
