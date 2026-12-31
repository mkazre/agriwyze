<?php

namespace App\Models;

class Booking extends FarmModel
{
    public const STATUS = ['asked' => 'Waiting for an answer', 'agreed' => 'Agreed', 'declined' => 'Not possible', 'off' => 'Cancelled', 'done' => 'Finished'];

    protected $casts = ['at' => 'datetime', 'again_on' => 'date', 'price' => 'float', 'share' => 'boolean'];

    public function expert()
    {
        return $this->belongsTo(Expert::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function diagnosis()
    {
        return $this->belongsTo(Diagnosis::class);
    }

    public function notes()
    {
        return $this->hasMany(BookingNote::class);
    }

    /** Records are open to the expert only while the booking is agreed, and for a week after its day at most. */
    public function shared(): bool
    {
        return $this->share && $this->status === 'agreed' && $this->at->copy()->addDays(7)->isFuture();
    }
}
