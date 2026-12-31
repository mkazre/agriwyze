<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PoolJoin extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['quantity' => 'float', 'paid' => 'boolean'];

    public function farm()
    {
        return $this->belongsTo(Farm::class);
    }

    public function pool()
    {
        return $this->belongsTo(Pool::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
