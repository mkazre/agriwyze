<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderLine extends Model
{
    protected $guarded = ['id'];

    public $timestamps = false;

    protected $casts = ['unit_price' => 'float', 'tax_rate' => 'float', 'net' => 'float', 'tax' => 'float', 'commission' => 'float'];

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }
}
