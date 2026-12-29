<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SupplierPayout extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['date' => 'date', 'amount' => 'float'];
}
