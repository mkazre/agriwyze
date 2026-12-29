<?php

namespace App\Models;

class CartItem extends FarmModel
{
    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}
