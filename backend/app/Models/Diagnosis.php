<?php

namespace App\Models;

class Diagnosis extends FarmModel
{
    protected $casts = ['images' => 'array', 'result' => 'array'];

    public function cycle()
    {
        return $this->belongsTo(Cycle::class);
    }

    public function animal()
    {
        return $this->belongsTo(Animal::class);
    }

    public function previous()
    {
        return $this->belongsTo(Diagnosis::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
