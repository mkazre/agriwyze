<?php

namespace App\Models;

class ExchangeRate extends FarmModel
{
    protected $casts = ['date' => 'date', 'rate' => 'float'];
}
