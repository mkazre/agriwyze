<?php

namespace App\Services;

use App\Models\AnimalEvent;
use App\Models\Cycle;
use App\Models\Task;
use App\Models\Treatment;

/** Production and money KPIs for one cycle. Costs come from the ledger, never from a second copy. */
class CycleMetrics
{
    public function __construct(private Reports $reports) {}

    public function for(Cycle $cycle): array
    {
        $def = $cycle->definition();
        $r = $cycle->dailyRecords()->orderBy('date')->get();
        $pl = $this->reports->profitAndLoss(null, null, $cycle->id);
        $harvested = (float) $cycle->harvests()->sum('quantity_kg');
        $lost = (float) $cycle->harvests()->sum('loss_kg');
        $end = $cycle->ended_on ?? today();
        $age = $cycle->age($end);
        $dead = $r->sum('deaths');
        $alive = max(0, $cycle->quantity - $dead - $r->sum('culls'));
        $feed = $r->sum('feed_kg');
        $weighed = $r->whereNotNull('avg_weight_kg')->last();
        $weight = $weighed?->avg_weight_kg;
        $weightIsOld = $weighed && $weighed->date->diffInDays($end) > 3;
        $cost = $pl['total_cost'];
        $budget = (float) $cycle->budgets()->sum('amount');
        $k = [];
        $add = function (string $key, string $label, $value, string $unit = '', ?string $state = null, ?string $hint = null) use (&$k) {
            if ($value !== null) {
                $k[$key] = compact('label', 'value', 'unit', 'state', 'hint');
            }
        };
        $div = fn ($a, $b, $p = 2) => $b > 0 ? round($a / $b, $p) : null;
        $compare = fn ($v, $target) => $v === null || ! $target ? null : ($v <= $target ? 'good' : ($v <= $target * 1.25 ? 'warning' : 'critical'));

        $add('age', 'Age', $age, 'days');
        $engine = $def['engine'] ?? 'herd';
        $output = null; // kilograms, litres or eggs that costs can be spread over

        if ($engine !== 'crop') {
            $add('alive', 'On hand', $alive, $def['unit'] ?? 'head');
            if ($cycle->quantity > 0) {
                $mortality = round($dead / $cycle->quantity * 100, 1);
                $add('mortality', 'Mortality', $mortality, '%', $compare($mortality, $def['target_mortality'] ?? 5), 'Target: under '.($def['target_mortality'] ?? 5).'%');
            }
        }
        if (in_array($engine, ['broiler', 'fish'], true)) {
            $add('weight', 'Average weight', $weight, 'kg', $weightIsOld ? 'warning' : null, $weighed ? 'Weighed '.$weighed->date->format('j M').($weightIsOld ? '. Weigh again.' : '') : null);
            $liveKg = $weight ? $alive * $weight : null;
            // Compare like with like: feed, birds and age on the day of the last weighing, not today.
            $then = $weighed ? $r->filter(fn ($d) => $d->date->lte($weighed->date)) : $r;
            $aliveThen = max(0, $cycle->quantity - $then->sum('deaths') - $then->sum('culls'));
            $ageThen = $weighed ? $cycle->age($weighed->date) : 0;
            $fcr = $weight ? $div($then->sum('feed_kg'), $aliveThen * $weight) : null;
            $add('fcr', 'Feed conversion', $fcr, 'kg feed/kg', $compare($fcr, $def['target_fcr'] ?? null), 'Target: '.($def['target_fcr'] ?? '-').' or lower');
            if ($engine === 'broiler' && $fcr && $ageThen && $cycle->quantity) {
                $add('epef', 'Efficiency factor', round($aliveThen / $cycle->quantity * 100 * $weight / ($ageThen * $fcr) * 100), '', hint: 'Growth, feed and survival in one figure. Above 300 is very good');
            }
            $add('cost_head', 'Cost per live '.($engine === 'fish' ? 'fish' : 'bird'), $div($cost, $alive), 'money');
            $output = $liveKg;
        } elseif ($engine === 'layer') {
            $recent = $r->filter(fn ($d) => $d->date->gte($end->copy()->subDays(7)) && $d->eggs > 0);
            $add('hen_day', 'Hen-day production (7 days)', $div($recent->avg('eggs') * 100, $alive, 1), '%');
            $add('eggs', 'Eggs collected', $r->sum('eggs'), 'eggs');
            $add('broken', 'Broken', $div($r->sum('eggs_broken') * 100, $r->sum('eggs'), 1), '%');
            $output = $r->sum('eggs') - $r->sum('eggs_broken');
            $add('feed_dozen', 'Feed per dozen eggs', $div($feed * 12, $output), 'kg');
            $add('cost_tray', 'Cost per tray of 30', $div($cost * 30, $output), 'money');
        } elseif ($engine === 'dairy') {
            $recent = $r->filter(fn ($d) => $d->date->gte($end->copy()->subDays(7)) && $d->milk_l > 0);
            $add('milk_cow', 'Milk per cow (7 days)', $div($recent->avg('milk_l'), $alive, 1), 'L/day');
            $output = $r->sum('milk_l');
            $add('milk', 'Milk total', round($output, 1), 'L');
        } elseif ($engine === 'herd') {
            $gains = AnimalEvent::where('type', 'weight')->whereHas('animal', fn ($q) => $q->where('cycle_id', $cycle->id))
                ->orderBy('date')->get()->groupBy('animal_id')->map(function ($w) {
                    $days = $w->first()->date->diffInDays($w->last()->date);

                    return $days >= 7 ? ($w->last()->value - $w->first()->value) / $days : null;
                })->filter(fn ($g) => $g !== null);
            $add('adg', 'Average daily gain', $gains->isEmpty() ? null : round($gains->avg(), 3), 'kg/day', $gains->isEmpty() ? null : ($gains->avg() > 0 ? 'good' : 'critical'));
            $add('cost_day', 'Cost per head per day', $alive && $age ? round($cost / $alive / $age, 3) : null, 'money');
        } elseif ($engine === 'crop') {
            $add('yield_ha', 'Yield', $cycle->hectares ? $div($harvested, $cycle->hectares, 0) : null, 'kg/ha', hint: 'Target: '.number_format($def['target_yield_ha'] ?? 0).' kg/ha');
            $add('cost_ha', 'Cost per hectare', $cycle->hectares ? $div($cost, $cycle->hectares) : null, 'money');
            $add('rain', 'Rain and irrigation', round($r->sum('rain_mm') + ($cycle->hectares ? $r->sum('water_l') / ($cycle->hectares * 10000) : 0), 1), 'mm');
        }
        if ($harvested > 0) {
            $output = $engine === 'crop' || $output === null ? $harvested : $output;
            $loss = $div($lost * 100, $harvested + $lost, 1);
            $add('loss', 'Harvest loss', $loss, '%', $compare($loss, 5));
        }
        $unitCost = $output ? $div($cost, $output, 3) : null;
        $add('unit_cost', 'Break-even price', $unitCost, 'money', $unitCost && $cycle->target_price && ! $weightIsOld ? ($unitCost < $cycle->target_price ? 'good' : 'critical') : null,
            'Cost so far per '.match ($engine) { 'layer' => 'egg', 'dairy' => 'litre', default => 'kg' }.($weightIsOld ? ', at the last weight' : ''));
        $add('income', 'Income', $pl['total_income'], 'money');
        $add('cost', 'Cost', $cost, 'money', $budget ? $compare($cost, $budget) : null, $budget ? 'Budget: '.number_format($budget, 2) : null);
        $add('margin', 'Margin so far', $pl['net'], 'money', $pl['net'] >= 0 ? 'good' : 'warning');

        return ['kpis' => $k, 'pl' => $pl, 'alive' => $alive, 'budget' => $budget, 'series' => $this->series($r, $engine), 'records' => $r->count()];
    }

    private function series($records, string $engine): array
    {
        [$field, $label] = match ($engine) {
            'layer' => ['eggs', 'Eggs per day'],
            'dairy' => ['milk_l', 'Milk per day (L)'],
            'crop' => ['rain_mm', 'Rain (mm)'],
            default => ['feed_kg', 'Feed per day (kg)'],
        };

        return ['label' => $label, 'points' => $records->take(-60)->map(fn ($d) => ['x' => $d->date->format('j M'), 'y' => (float) $d->$field])->values()->all()];
    }

    /** Creates the enterprise's task calendar for a new cycle. */
    public function schedule(Cycle $cycle): void
    {
        foreach ($cycle->definition()['tasks'] ?? [] as [$day, $title, $instructions]) {
            $due = $cycle->bornOn()->addDays($day);
            // A batch that joins us late has these behind it. They must not show as missed work.
            $before = $due->lt(today()->subDays(3)) || ($due->lt($cycle->started_on) && $cycle->start_age > 0);
            Task::create(['cycle_id' => $cycle->id, 'title' => $title, 'instructions' => $instructions, 'due_on' => $due, 'priority' => $day <= 1 ? 'high' : 'normal'] + ($before ? ['completed_at' => now(), 'outcome' => 'before'] : []));
        }
    }

    /** Date from which everything in the cycle is clear of withdrawal periods, or null if already clear. */
    public function clearFrom(Cycle $cycle): ?\Illuminate\Support\Carbon
    {
        return collect($this->waits($cycle))->filter()->max();
    }

    /** @return array{meat: \Illuminate\Support\Carbon|null, milk: \Illuminate\Support\Carbon|null} "meat" is also the wait before a harvest, "milk" also eggs */
    public function waits(Cycle $cycle): array
    {
        $all = Treatment::where(fn ($q) => $q->where('cycle_id', $cycle->id)->orWhereHas('animal', fn ($a) => $a->where('cycle_id', $cycle->id)))->get();
        $last = function (string $days) use ($all) {
            $d = $all->map(fn ($t) => $t->date->copy()->addDays($t->$days))->max();

            return $d && $d->isAfter(today()) ? $d : null;
        };
        $fields = $cycle->definition()['fields'] ?? [];

        return ['meat' => $last('withdrawal_days'), 'milk' => array_intersect(['eggs', 'milk_l'], $fields) ? $last('milk_egg_withdrawal_days') : null];
    }
}
