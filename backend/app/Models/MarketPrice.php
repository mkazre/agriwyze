<?php

namespace App\Models;

class MarketPrice extends FarmModel
{
    protected $casts = ['date' => 'date', 'price' => 'float', 'transport_cost' => 'float', 'expected_loss_percent' => 'float'];
}
