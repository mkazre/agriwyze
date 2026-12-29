<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    public const STATUS = ['placed' => 'Waiting for payment', 'paid' => 'Paid, being prepared', 'packed' => 'Packed', 'shipped' => 'On the way', 'delivered' => 'Delivered', 'cancelled' => 'Cancelled'];

    protected $guarded = ['id'];

    protected $casts = ['subtotal' => 'float', 'discount' => 'float', 'tax' => 'float', 'total' => 'float'];

    public function lines()
    {
        return $this->hasMany(OrderLine::class);
    }

    public function farm()
    {
        return $this->belongsTo(Farm::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function charges()
    {
        return $this->hasMany(Charge::class);
    }
}
