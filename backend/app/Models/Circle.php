<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Circle extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['share' => 'float', 'rate' => 'float', 'closed_at' => 'datetime'];

    public function people()
    {
        return $this->hasMany(CirclePerson::class);
    }

    public function entries()
    {
        return $this->hasMany(CircleEntry::class);
    }

    public function meetings()
    {
        return $this->hasMany(CircleMeeting::class);
    }
}
