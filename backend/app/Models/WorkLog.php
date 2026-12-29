<?php

namespace App\Models;

class WorkLog extends FarmModel
{
    protected $casts = ['date' => 'date', 'units' => 'float', 'amount' => 'float', 'posted' => 'boolean'];

    public function worker()
    {
        return $this->belongsTo(Worker::class);
    }

    public function cycle()
    {
        return $this->belongsTo(Cycle::class);
    }
}
