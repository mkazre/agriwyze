<?php

namespace App\Models;

class Treatment extends FarmModel
{
    protected $casts = ['date' => 'date'];

    public function cycle()
    {
        return $this->belongsTo(Cycle::class);
    }

    public function animal()
    {
        return $this->belongsTo(Animal::class);
    }
}
