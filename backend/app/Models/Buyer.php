<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** What we know about a person as a buyer. Farmers can buy as well. */
class Buyer extends Model
{
    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $guarded = [];

    protected $casts = ['latitude' => 'float', 'longitude' => 'float', 'barred_at' => 'datetime'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
