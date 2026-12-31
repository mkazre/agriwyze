<?php

namespace App\Models;

/** What a buyer asked a farm for. The farm sees its own; the buyer is found through of(). */
class MarketOrder extends FarmModel
{
    public const STATUS = ['asked' => 'Waiting for an answer', 'accepted' => 'Agreed', 'ready' => 'Ready', 'handed' => 'Handed over', 'done' => 'Finished', 'refused' => 'Refused', 'cancelled' => 'Cancelled', 'expired' => 'No answer in time'];

    public const OPEN = ['asked', 'accepted', 'ready', 'handed'];

    protected $casts = ['quantity' => 'float', 'price' => 'float', 'asked' => 'float', 'delivery_fee' => 'float', 'paid' => 'float', 'wanted_on' => 'date', 'paid_said_at' => 'datetime', 'accepted_at' => 'datetime', 'handed_at' => 'datetime', 'done_at' => 'datetime'];

    public static function of(User $u)
    {
        return self::withoutGlobalScope('farm')->where('buyer_id', $u->id);
    }

    public function total(): float
    {
        return round($this->quantity * $this->price + $this->delivery_fee, 2);
    }

    /** To pay before the goods change hands. */
    public function first(): float
    {
        return round($this->total() * $this->deposit / 100, 2);
    }

    public function agreed(): bool
    {
        return in_array($this->status, ['accepted', 'ready', 'handed', 'done'], true);
    }

    public function tone(): string
    {
        return in_array($this->status, ['refused', 'cancelled', 'expired'], true) ? '' : (in_array($this->status, ['asked'], true) ? 'warning' : 'good');
    }

    public function listing()
    {
        return $this->belongsTo(Listing::class)->withoutGlobalScope('farm');
    }

    public function buyer()
    {
        return $this->belongsTo(User::class, 'buyer_id');
    }

    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }

    public function reviews()
    {
        return $this->hasMany(MarketReview::class);
    }
}
