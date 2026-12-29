<?php

namespace App\Models;

/** A farm building, pond or field worked out by the farm builder, and the request to build it. */
class Design extends FarmModel
{
    public const STATUS = ['saved' => 'Saved', 'requested' => 'Sent to us', 'quoted' => 'Quote ready', 'accepted' => 'You accepted', 'building' => 'Being built', 'built' => 'Built', 'declined' => 'Closed'];

    protected $casts = ['input' => 'array', 'requested_at' => 'datetime', 'estimate' => 'float', 'quote' => 'float', 'unread' => 'boolean'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
