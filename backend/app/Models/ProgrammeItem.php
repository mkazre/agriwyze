<?php

namespace App\Models;

use App\Support\Medicine;
use Illuminate\Support\Carbon;

/** One line of a batch's treatment programme: what to give or look for, and when. */
class ProgrammeItem extends FarmModel
{
    // The same as the table's own defaults, so a new line can be used before it is read back.
    protected $attributes = ['state' => 'on', 'mode' => 'do', 'done_count' => 0];

    protected $casts = ['uses' => 'array', 'months' => 'array', 'starts_on' => 'date', 'until' => 'date', 'last_on' => 'date'];

    public function cycle()
    {
        return $this->belongsTo(Cycle::class);
    }

    public function tasks()
    {
        return $this->hasMany(Task::class);
    }

    public function medicine(): ?array
    {
        return Medicine::find($this->uses[0] ?? null);
    }

    public function kind(): string
    {
        return $this->mode === 'check' ? 'check' : ($this->medicine()['kind'] ?? 'other');
    }

    /** The day it is next due, or null when it is finished. */
    public function next(?Carbon $after = null, ?int $count = null): ?Carbon
    {
        $last = $after ?? $this->last_on;
        $count ??= $this->done_count;
        if (! $this->every) {
            if (! $this->months) {
                return $count > 0 ? null : $this->starts_on->copy();
            }
            if (! $last) {
                return $this->starts_on->copy();
            }
            // Some vaccines only hold after a second dose, the first time they are given.
            if ($count === 1 && $this->booster()) {
                return $last->copy()->addDays($this->booster());
            }

            return self::inSeason($last->copy()->addMonthNoOverflow()->startOfMonth(), $this->months);
        }
        $steps = array_map('intval', explode(',', $this->every));
        $due = $last ? $last->copy()->addDays(max(1, $steps[max(0, $count - 1) % count($steps)])) : $this->starts_on->copy();
        $due = $this->months ? self::inSeason($due, $this->months) : $due;

        return $due && $this->until && $due->gt($this->until) ? null : $due;
    }

    /** Days until the second dose, for a vaccine that needs one the first time. */
    public function booster(): ?int
    {
        return $this->medicine()['booster'] ?? null;
    }

    /** This day if its month is one of them, or else the first day of the next one that is. */
    public static function inSeason(Carbon $d, array $months): ?Carbon
    {
        for ($i = 0; $i < 13; $i++) {
            if (in_array($d->month, $months)) {
                return $d;
            }
            $d = $d->copy()->addMonthNoOverflow()->startOfMonth();
        }

        return null;
    }

    /** @return list<Carbon> every date it is due up to $to, starting with the open one */
    public function dates(Carbon $to, ?Carbon $open = null): array
    {
        $out = [];
        $d = $open ?? $this->next();
        for ($n = $this->done_count; $d && $d->lte($to) && count($out) < 60; $n++) {
            $out[] = $d;
            // A late job is done today at the earliest.
            $d = $this->next($d->copy()->max(today()), $n + 1);
        }

        return $out;
    }

    public function rhythm(): string
    {
        $months = $this->months ? implode(', ', array_map(fn ($m) => Carbon::create(2026, $m, 1)->format('M'), $this->months)) : null;
        $every = match (true) {
            ! $this->every => $this->months ? (['', 'Once', 'Twice'][count($this->months)] ?? count($this->months).' times').' a year' : 'Once',
            str_contains($this->every, ',') => 'Every '.str_replace(',', ', ', $this->every).' days',
            $this->every === '7' => 'Every week',
            (int) $this->every % 7 === 0 && (int) $this->every < 60 => 'Every '.((int) $this->every / 7).' weeks',
            default => "Every {$this->every} days",
        };

        return $every.($months ? (count($this->months) === 12 ? '' : ", {$months}") : '').($this->until ? ', until '.$this->until->format('j M') : '');
    }
}
