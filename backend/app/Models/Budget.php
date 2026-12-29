<?php

namespace App\Models;

class Budget extends FarmModel
{
    protected $casts = ['amount' => 'float'];

    public function cycle()
    {
        return $this->belongsTo(Cycle::class);
    }

    public function account()
    {
        return $this->belongsTo(Account::class);
    }
}
