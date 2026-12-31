<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MarketReview extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['of_farm' => 'boolean', 'hidden' => 'boolean'];

    public function buyer()
    {
        return $this->belongsTo(User::class, 'buyer_id');
    }

    public function farm()
    {
        return $this->belongsTo(Farm::class);
    }

    public function order()
    {
        return $this->belongsTo(MarketOrder::class, 'market_order_id')->withoutGlobalScope('farm');
    }
}
