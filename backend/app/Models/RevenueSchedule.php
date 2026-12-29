<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RevenueSchedule extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['starts_on' => 'date', 'ends_on' => 'date', 'amount' => 'float', 'recognised' => 'float'];

    /** How much of this has been earned by the end of a day. */
    public function earnedBy(\Carbon\CarbonInterface $day): float
    {
        $all = max(1, (int) $this->starts_on->diffInDays($this->ends_on));
        $gone = min($all, max(0, (int) $this->starts_on->diffInDays($day->copy()->startOfDay()->addDay(), false)));

        return $gone === $all ? $this->amount : round($this->amount * $gone / $all, 2);
    }
}
