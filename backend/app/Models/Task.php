<?php

namespace App\Models;

class Task extends FarmModel
{
    protected $casts = ['due_on' => 'date', 'completed_at' => 'datetime'];

    public function cycle()
    {
        return $this->belongsTo(Cycle::class);
    }

    public function worker()
    {
        return $this->belongsTo(Worker::class);
    }
}
