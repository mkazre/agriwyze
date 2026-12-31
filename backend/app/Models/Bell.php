<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One notification for one person. */
class Bell extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected $casts = ['read_at' => 'datetime', 'created_at' => 'datetime'];

    /** Farms are fully apart: on a farm you see what belongs to it, or to you yourself, and never another farm's news. */
    public static function shown(int $user)
    {
        $farm = request()->is('platform*', 'buyer*') ? null : app(\App\Support\CurrentFarm::class)->id();

        return self::where('user_id', $user)->where(fn ($q) => $q->whereNull('farm_id')->when($farm, fn ($w) => $w->orWhere('farm_id', $farm)));
    }

    public function farm()
    {
        return $this->belongsTo(Farm::class);
    }
}
