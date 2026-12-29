<?php

namespace App\Models;

class Valuation extends FarmModel
{
    protected $casts = ['date' => 'date', 'fair_value' => 'float'];

    public function cycle()
    {
        return $this->belongsTo(Cycle::class);
    }
}
