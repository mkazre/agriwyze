<?php

namespace App\Models;

use App\Support\Shelf;

class Receipt extends FarmModel
{
    public const STATUS = ['queued' => 'Reading', 'running' => 'Reading', 'read' => 'Check it', 'failed' => 'Fill it in yourself', 'saved' => 'In your books', 'dropped' => 'Not used'];

    protected $casts = ['papers' => 'array', 'data' => 'array', 'date' => 'date', 'total' => 'float'];

    protected static function booted(): void
    {
        static::deleting(fn (self $r) => Shelf::delete($r->papers));
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }

    public function busy(): bool
    {
        return in_array($this->status, ['queued', 'running'], true);
    }
}
