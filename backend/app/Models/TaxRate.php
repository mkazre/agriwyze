<?php

namespace App\Models;

class TaxRate extends FarmModel
{
    protected $casts = ['effective_from' => 'date', 'rate' => 'float'];
}
