<?php

namespace App\Models;

class DailyRecord extends FarmModel
{
    protected $casts = ['date' => 'date', 'feed_kg' => 'float', 'water_l' => 'float', 'milk_l' => 'float', 'avg_weight_kg' => 'float', 'temp_min' => 'float', 'temp_max' => 'float', 'rain_mm' => 'float'];

    public function cycle()
    {
        return $this->belongsTo(Cycle::class);
    }
}
