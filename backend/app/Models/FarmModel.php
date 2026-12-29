<?php

namespace App\Models;

use App\Support\CurrentFarm;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Base for every farm-owned record. Reads are limited to the current farm and
 * fail closed: with no farm resolved, queries return nothing.
 */
abstract class FarmModel extends Model
{
    protected $guarded = ['id', 'farm_id'];

    protected static function boot(): void
    {
        parent::boot();

        static::addGlobalScope('farm', fn (Builder $q) => $q->where(
            $q->getModel()->getTable().'.farm_id', app(CurrentFarm::class)->id() ?? 0
        ));

        static::creating(function (self $model) {
            $model->farm_id = app(CurrentFarm::class)->id()
                ?? throw new \LogicException('No farm selected.');
            app(\App\Support\Access::class)->creating($model);
        });
    }

    public function farm()
    {
        return $this->belongsTo(Farm::class);
    }
}
