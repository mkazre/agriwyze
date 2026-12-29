<?php

namespace App\Models;

class StockMovement extends FarmModel
{
    protected $casts = ['date' => 'date', 'quantity' => 'float', 'unit_cost' => 'float'];

    public function item()
    {
        return $this->belongsTo(Item::class);
    }

    public function cycle()
    {
        return $this->belongsTo(Cycle::class);
    }
}
