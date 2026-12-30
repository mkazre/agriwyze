<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** The weather at one rounded point on the map. Shared: it holds nothing about any farm. */
class WeatherPoint extends Model
{
    protected $primaryKey = 'key';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = [];

    protected $casts = ['forecast' => 'array', 'history' => 'array', 'forecast_at' => 'datetime', 'expires_at' => 'datetime', 'history_at' => 'datetime', 'tried_at' => 'datetime'];

    /** @return array{0: float, 1: float} */
    public function spot(): array
    {
        return array_map('floatval', explode(',', $this->key));
    }
}
