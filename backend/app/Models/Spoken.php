<?php

namespace App\Models;

class Spoken extends FarmModel
{
    protected $casts = ['items' => 'array'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function busy(): bool
    {
        return in_array($this->status, ['queued', 'running'], true);
    }
}
