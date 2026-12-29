<?php

namespace App\Models;

class Account extends FarmModel
{
    protected $casts = ['active' => 'boolean'];

    public function lines()
    {
        return $this->hasMany(JournalLine::class);
    }
}
