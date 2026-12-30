<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Open data we have fetched, by what it is about. It holds nothing written by a farm. */
class LiveData extends Model
{
    protected $table = 'live_data';

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = [];

    protected $casts = ['data' => 'array', 'fetched_at' => 'datetime', 'tried_at' => 'datetime'];
}
