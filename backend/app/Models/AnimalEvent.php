<?php

namespace App\Models;

class AnimalEvent extends FarmModel
{
    protected $casts = ['date' => 'date', 'value' => 'float'];

    public function animal()
    {
        return $this->belongsTo(Animal::class);
    }
}
