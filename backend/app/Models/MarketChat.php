<?php

namespace App\Models;

class MarketChat extends FarmModel
{
    protected $casts = ['new_farm' => 'boolean', 'new_buyer' => 'boolean', 'blocked' => 'boolean'];

    public static function of(User $u)
    {
        return self::withoutGlobalScope('farm')->where('buyer_id', $u->id);
    }

    public function listing()
    {
        return $this->belongsTo(Listing::class)->withoutGlobalScope('farm');
    }

    public function buyer()
    {
        return $this->belongsTo(User::class, 'buyer_id');
    }

    public function messages()
    {
        return $this->hasMany(MarketMessage::class);
    }
}
