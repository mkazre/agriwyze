<?php

namespace App\Models;

class Payment extends FarmModel
{
    protected $casts = ['date' => 'date', 'amount' => 'float', 'exchange_rate' => 'float'];

    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }

    public function account()
    {
        return $this->belongsTo(Account::class);
    }
}
