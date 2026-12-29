<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A question for our team. Not tied to the open farm, because our team reads them all. */
class Ticket extends Model
{
    public const STATUS = ['open' => 'Waiting for our team', 'answered' => 'Answered', 'closed' => 'Closed'];

    protected $guarded = ['id'];

    protected $casts = ['unread' => 'boolean'];

    public function messages()
    {
        return $this->hasMany(TicketMessage::class)->orderBy('id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function farm()
    {
        return $this->belongsTo(Farm::class);
    }
}
