<?php

namespace App\Models;

class JournalEntry extends FarmModel
{
    protected $casts = ['date' => 'date'];

    public function lines()
    {
        return $this->hasMany(JournalLine::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
