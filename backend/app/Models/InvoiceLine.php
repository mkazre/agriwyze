<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InvoiceLine extends Model
{
    protected $guarded = ['id'];

    public $timestamps = false;

    protected $casts = ['quantity' => 'float', 'unit_price' => 'float', 'tax_rate' => 'float'];

    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }

    public function account()
    {
        return $this->belongsTo(Account::class);
    }

    public function item()
    {
        return $this->belongsTo(Item::class);
    }

    public function cycle()
    {
        return $this->belongsTo(Cycle::class);
    }
}
