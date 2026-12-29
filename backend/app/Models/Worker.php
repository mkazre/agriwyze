<?php

namespace App\Models;

class Worker extends FarmModel
{
    protected $casts = ['rate' => 'float', 'active' => 'boolean'];

    public function logs()
    {
        return $this->hasMany(WorkLog::class);
    }
}
