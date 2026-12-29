<?php

namespace App\Models;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class Reminder extends FarmModel
{
    protected $casts = ['starts_on' => 'date', 'ends_on' => 'date', 'active' => 'boolean'];

    public function cycle()
    {
        return $this->belongsTo(Cycle::class);
    }

    public function dueOn(Carbon $day): bool
    {
        if (! $this->active || $day->lt($this->starts_on) || ($this->ends_on && $day->gt($this->ends_on))) {
            return false;
        }

        return match ($this->repeat) {
            'once' => $day->isSameDay($this->starts_on),
            'weekly' => $day->dayOfWeek === $this->starts_on->dayOfWeek,
            // The 31st falls on the last day of shorter months.
            'monthly' => $day->day === min($this->starts_on->day, $day->daysInMonth),
            'yearly' => $day->month === $this->starts_on->month && $day->day === min($this->starts_on->day, $day->daysInMonth),
            default => true,
        };
    }

    /** Every occurrence from today, in time order, with those already done marked. */
    public static function upcoming(int $days): Collection
    {
        $from = today();
        $rows = self::with('cycle')->where('active', true)->whereDate('starts_on', '<=', $from->copy()->addDays($days))
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $from))
            ->where(fn ($q) => $q->whereNull('cycle_id')->orWhereHas('cycle', fn ($c) => $c->where('status', 'active')))->get();
        $done = DB::table('reminder_ticks')->whereIn('reminder_id', $rows->pluck('id'))->whereDate('date', '>=', $from)->get()->map(fn ($t) => $t->reminder_id.'|'.substr($t->date, 0, 10))->flip();
        $out = collect();
        for ($i = 0; $i < $days; $i++) {
            $day = $from->copy()->addDays($i);
            foreach ($rows as $r) {
                if ($r->dueOn($day)) {
                    $date = $day->toDateString();
                    $out->push(['id' => $r->id, 'date' => $date, 'time' => $r->time, 'title' => $r->title, 'details' => $r->details, 'cycle_id' => $r->cycle_id, 'done' => isset($done[$r->id.'|'.$date])]);
                }
            }
        }

        return $out->sortBy(fn ($o) => $o['date'].$o['time'])->values();
    }

    public function tick(string $date): void
    {
        DB::table('reminder_ticks')->insertOrIgnore(['reminder_id' => $this->id, 'date' => $date, 'user_id' => auth()->id(), 'created_at' => now()]);
    }
}
