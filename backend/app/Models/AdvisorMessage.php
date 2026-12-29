<?php

namespace App\Models;

class AdvisorMessage extends FarmModel
{
    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
