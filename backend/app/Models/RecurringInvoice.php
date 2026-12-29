<?php

namespace App\Models;

class RecurringInvoice extends FarmModel
{
    protected $casts = ['next_on' => 'date', 'ends_on' => 'date', 'post' => 'boolean', 'active' => 'boolean'];

    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }

    public static function step(\Illuminate\Support\Carbon $d, string $every): \Illuminate\Support\Carbon
    {
        return match ($every) {
            'week' => $d->copy()->addWeek(), 'quarter' => $d->copy()->addMonthsNoOverflow(3), 'year' => $d->copy()->addYearNoOverflow(), default => $d->copy()->addMonthNoOverflow(),
        };
    }
}
