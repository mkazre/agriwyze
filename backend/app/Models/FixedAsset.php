<?php

namespace App\Models;

class FixedAsset extends FarmModel
{
    protected $casts = ['acquired_on' => 'date', 'depreciated_to' => 'date', 'cost' => 'float', 'salvage_value' => 'float', 'accumulated_depreciation' => 'float'];
}
