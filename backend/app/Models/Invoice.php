<?php

namespace App\Models;

class Invoice extends FarmModel
{
    protected $casts = ['date' => 'date', 'due_on' => 'date', 'exchange_rate' => 'float', 'subtotal' => 'float', 'tax' => 'float', 'total' => 'float', 'paid' => 'float'];

    public function contact()
    {
        return $this->belongsTo(Contact::class);
    }

    public function lines()
    {
        return $this->hasMany(InvoiceLine::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }
}
