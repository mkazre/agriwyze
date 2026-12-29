<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Farm extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['enterprises' => 'array', 'books_locked_until' => 'date', 'hectares' => 'float'];

    public function users()
    {
        return $this->belongsToMany(User::class)->withPivot('role')->withTimestamps();
    }
}
