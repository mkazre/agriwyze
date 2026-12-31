<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Farm extends Model
{
    protected $guarded = ['id'];

    public function subscription()
    {
        return $this->hasOne(Subscription::class);
    }

    protected static function booted(): void
    {
        // The weather follows the farm when its place changes. A pin on the map always wins over the name of a district.
        static::saving(function (self $f) {
            if ($f->isDirty(['region', 'street', 'country', 'latitude', 'longitude'])) {
                $p = \App\Support\Place::point($f->region ?: $f->street, $f->country, $f->latitude, $f->longitude);
                $f->forceFill(['weather_key' => $p['key'] ?? null, 'weather_place' => $p['name'] ?? null]);
            }
        });
    }

    protected $casts = ['onboarded_at' => 'datetime', 'enterprises' => 'array', 'market' => 'array', 'share_signs' => 'boolean', 'books_locked_until' => 'date', 'hectares' => 'float'];

    public function users()
    {
        return $this->belongsToMany(User::class)->withPivot('role')->withTimestamps();
    }
}
