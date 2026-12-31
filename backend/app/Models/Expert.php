<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Expert extends Model
{
    protected $guarded = ['id'];

    public const KINDS = ['vet' => 'Vet', 'agronomist' => 'Agronomist', 'other' => 'Farm adviser'];

    protected $casts = ['latitude' => 'float', 'longitude' => 'float', 'visit_price' => 'float', 'call_price' => 'float'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function bookings()
    {
        return $this->hasMany(Booking::class)->withoutGlobalScope('farm');
    }

    /** @return array{0: ?float, 1: int} */
    public function score(): array
    {
        $b = $this->bookings()->whereNotNull('stars');

        return [($n = $b->count()) ? round((float) $b->avg('stars'), 1) : null, $n];
    }
}
