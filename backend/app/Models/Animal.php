<?php

namespace App\Models;

class Animal extends FarmModel
{
    protected $casts = ['born_on' => 'date'];

    public function cycle()
    {
        return $this->belongsTo(Cycle::class);
    }

    public function dam()
    {
        return $this->belongsTo(Animal::class);
    }

    public function sire()
    {
        return $this->belongsTo(Animal::class);
    }

    public function events()
    {
        return $this->hasMany(AnimalEvent::class);
    }

    public function treatments()
    {
        return $this->hasMany(Treatment::class);
    }
}
