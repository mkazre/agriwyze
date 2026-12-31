<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MarketReport extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['done_at' => 'datetime'];

    public function listing()
    {
        return $this->belongsTo(Listing::class)->withoutGlobalScope('farm');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
