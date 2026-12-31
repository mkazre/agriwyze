<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LessonPass extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['passed_at' => 'datetime'];
}
