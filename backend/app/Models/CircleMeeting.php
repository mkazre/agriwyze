<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CircleMeeting extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['at' => 'datetime', 'came' => 'array'];
}
