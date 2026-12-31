<?php

namespace App\Models;

class NearbyWarning extends FarmModel
{
    protected $casts = ['last_on' => 'date', 'mine' => 'boolean'];
}
