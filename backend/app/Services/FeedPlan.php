<?php

namespace App\Services;

use App\Models\Cycle;
use App\Models\Reminder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Turns "100 cows" into kilograms, times, water, a shopping list and a cost. */
class FeedPlan
{
    public static function has(string $type): bool
    {
        return config("feeding.guides.{$type}") !== null;
    }

    /** Zimbabwe's grazing is green from November to April and dry from May to October. */
    public static function season(?Carbon $on = null): string
    {
        return in_array(($on ?? today())->month, [5, 6, 7, 8, 9, 10], true) ? 'dry' : 'green';
    }

    public static function rules(): array
    {
        return ['heads' => 'nullable|integer|min:1|max:1000000', 'stage' => 'nullable|array', 'stage.*' => 'nullable|integer|min:0|max:1000000', 'season' => 'nullable|in:green,dry', 'milk' => 'nullable|numeric|min:0|max:60', 'fish_g' => 'nullable|numeric|min:1|max:3000', 'price' => 'nullable|array', 'price.*' => 'nullable|numeric|min:0|max:10000'];
    }

    /** Splits a herd by the guide's usual shares. Rounding leftovers go to the biggest group. */
    public static function split(array $stages, int $heads): array
    {
        $counts = array_map(fn ($s) => (int) floor($heads * ($s['share'] ?? 0) / 100), $stages);
        $largest = array_key_first(array_filter($stages, fn ($s) => $s['share'] === max(array_column($stages, 'share'))));
        $counts[$largest] += $heads - array_sum($counts);

        return $counts;
    }

    /** Dairy meal: 0.5 kg for each litre above the first 5 (ILRI/KDDP), never over 8 kg without advice. */
    public static function dairyMeal(float $milk): float
    {
        return round(min(8, max(0, $milk - 5) * 0.5), 2);
    }

    /** Middle of the FAO table 24 range for semi-intensive ponds, as a share of body weight. */
    public static function fishRate(float $grams): float
    {
        return match (true) { $grams <= 5 => 0.075, $grams <= 20 => 0.04, $grams <= 100 => 0.025, default => 0.02 };
    }

    /** Starting numbers for a running cycle: animals still alive, in the stage their age puts them in. */
    public static function forCycle(Cycle $cycle): array
    {
        $alive = max(1, $cycle->quantity - (int) $cycle->dailyRecords()->sum('deaths') - (int) $cycle->dailyRecords()->sum('culls'));
        $age = $cycle->started_on->diffInDays(today(), false);
        $stage = collect(config("feeding.guides.{$cycle->enterprise}.ages", []))->filter(fn ($day) => $day <= max(0, $age))->keys()->last();

        $saved = array_diff_key($cycle->feed_plan ?? [], array_flip(['season', 'made_on', ...($stage ? ['stage', 'heads'] : [])]));

        return $saved + ['heads' => $alive] + ($stage ? ['stage' => [$stage => $alive]] : []);
    }

    public function make(string $type, array $in = []): array
    {
        $guide = config("feeding.guides.{$type}") ?? throw new \InvalidArgumentException('No feeding guide for this animal.');
        $season = $in['season'] ?? self::season();
        $phases = ! empty($guide['phases']);
        $heads = (int) ($in['heads'] ?? 100);
        $milk = (float) ($in['milk'] ?? 12);
        $grams = (float) ($in['fish_g'] ?? 100);
        if ($phases) {
            $counts = array_map(fn () => $heads, $guide['stages']);
        } elseif (array_filter($in['stage'] ?? [], fn ($v) => $v !== null && $v !== '')) {
            $counts = array_map('intval', array_intersect_key($in['stage'], $guide['stages'])) + array_map(fn () => 0, $guide['stages']);
            $heads = array_sum($counts);
        } else {
            $counts = self::split($guide['stages'], $heads);
        }

        $groups = [];
        $buy = [];
        foreach ($guide['stages'] as $key => $s) {
            $n = $counts[$key];
            $days = $s['days'] ?? 30;
            $lines = [];
            foreach ($s['feeds'] as [$feed, $green, $dry]) {
                $each = $season === 'dry' ? $dry : $green;
                $each = match ($each) { 'milk' => self::dairyMeal($milk), 'fish' => $grams / 1000 * self::fishRate($grams), default => (float) $each };
                if ($each <= 0) {
                    continue;
                }
                $def = config("feeding.feeds.{$feed}");
                $price = (float) ($in['price'][$feed] ?? $def['price']);
                $daily = $each * $n;
                $lines[] = ['feed' => $feed, 'name' => $def['name'], 'each' => round($each, 4), 'unit' => $feed === 'milk' ? 'L' : 'kg', 'daily' => round($daily, 2), 'grazed' => in_array($feed, ['veld', 'browse'], true)];
                $buy[$feed] ??= ['name' => $def['name'], 'own' => $def['own'], 'price' => $price, 'unit' => $feed === 'milk' ? 'L' : 'kg', 'kg' => 0, 'grazed' => in_array($feed, ['veld', 'browse'], true)];
                $buy[$feed]['kg'] += $daily * $days;
            }
            // Water: 1 litre per 10 kg live weight, plus 1.5 litres per litre of milk (ILRI/KDDP). Birds drink about twice their feed.
            $feedKg = array_sum(array_map(fn ($l) => $l['each'], $lines));
            $water = match (true) {
                $type === 'fish' => 0,
                in_array($type, ['broilers', 'layers', 'roadrunners', 'turkeys', 'rabbits'], true) => $feedKg * 2,
                $key === 'nursing' && $type === 'pigs' => 25,
                default => $s['weight'] / 10 + ($type === 'dairy' && $key === 'milking' ? 1.5 * $milk : 0),
            };
            $groups[$key] = ['name' => $s['name'], 'count' => $n, 'days' => $days, 'basis' => $s['basis'], 'why' => $s['why'], 'feeds' => $lines, 'water_each' => round($water, 2), 'water_daily' => round($water * $n)];
        }
        foreach ($buy as &$b) {
            $b['cost'] = round($b['kg'] * $b['price'], 2);
            $b['kg'] = round($b['kg'], 1);
            $b['bags'] = $b['own'] || $b['unit'] !== 'kg' ? null : (int) ceil($b['kg'] / 50);
        }
        unset($b);

        return [
            'type' => $type, 'animal' => config("enterprises.types.{$type}.name"), 'season' => $season, 'heads' => $heads, 'milk' => $milk, 'fish_g' => $grams, 'ask' => $guide['ask'] ?? null,
            'phases' => $phases, 'days' => $phases ? array_sum(array_column($guide['stages'], 'days')) : 30,
            'groups' => $groups, 'times' => $guide['times'], 'buy' => $buy, 'cost' => round(array_sum(array_column($buy, 'cost')), 2),
            'never' => $guide['never'], 'save' => $guide['save'], 'sources' => $guide['sources'],
            'mixes' => array_map(self::mix(...), $guide['mixes']), 'mix_steps' => $guide['mixes'] ? config('feeding.mix_steps') : [],
            'check' => collect($groups)->contains('basis', 'typical'),
        ];
    }

    public static function mix(string $key): array
    {
        $mix = config("feeding.mixes.{$key}");
        $protein = collect(config('feeds.ingredients'))->mapWithKeys(fn ($i) => [$i['name'] => $i['nutrients']['CP'] ?? 0])->all() + ['Milled hay or stover' => 5];
        $total = collect($mix['parts'])->map(fn ($kg, $name) => $kg * ($protein[$name] ?? 0) / 100)->sum();

        return $mix + ['protein' => round($total, 1)];
    }

    /** Saves the plan on a cycle and replaces its feeding reminders. Reminders the farmer wrote are untouched. */
    public function apply(Cycle $cycle, array $plan, array $input): void
    {
        // The reminders a plan makes belong to the plan, so they do not use up the package's own reminders.
        app(\App\Support\Access::class)->without(fn () => DB::transaction(function () use ($cycle, $plan, $input) {
            $cycle->update(['feed_plan' => $input + ['made_on' => today()->toDateString()]]);
            Reminder::where('cycle_id', $cycle->id)->where('source', 'feeding')->delete();
            $amounts = collect($plan['groups'])->where('count', '>', 0)->map(fn ($g) => $g['name'].' ('.$g['count'].'): '.collect($g['feeds'])->reject(fn ($f) => $f['grazed'])->map(fn ($f) => $f['name'].' '.self::amount($f['daily'], $f['unit']).' a day')->implode(', '))->filter(fn ($t) => ! str_ends_with($t, ': '))->implode("\n");
            if ($plan['phases']) {
                // Each phase has its own amounts, starting from the day the batch started.
                $from = $cycle->started_on->copy();
                foreach ($plan['groups'] as $g) {
                    $to = $from->copy()->addDays($g['days'] - 1);
                    if ($to->gte(today())) {
                        $text = collect($g['feeds'])->map(fn ($f) => $f['name'].': about '.self::amount($f['daily'], $f['unit']).' a day for '.$g['count'].' birds, on average over '.strtolower($g['name']))->implode("\n");
                        $this->remind($cycle, $plan['times'], $text, $from->max(today()), $to);
                    }
                    $from = $to->copy()->addDay();
                }

                return;
            }
            // Amounts change with the season, so these stop when it does and the farmer is asked to renew.
            $end = $this->seasonEnd($plan['season']);
            // Young birds move to the next feed at a set age.
            $next = collect(config("feeding.guides.{$plan['type']}.ages", []))->map(fn ($day) => $cycle->started_on->copy()->addDays($day - 1))->filter(fn ($d) => $d->gt(today()))->min();
            $end = $next ? $end->min($next) : $end;
            $this->remind($cycle, $plan['times'], $amounts, today(), $end->copy());
            Reminder::create(['cycle_id' => $cycle->id, 'title' => $cycle->name.': make the next feeding plan', 'details' => 'The season or the age of your animals has changed, so the amounts change too. Open the feeding guide and save a new plan. Change feed slowly.', 'time' => '07:00', 'repeat' => 'once', 'starts_on' => $end, 'source' => 'feeding']);
        }));
    }

    private function seasonEnd(string $season): Carbon
    {
        $end = $season === 'dry' ? today()->setDate(today()->year, 10, 31) : today()->setDate(today()->year, 4, 30);

        return $end->lte(today()) ? ($season === self::season() ? $end->addYear() : today()->addDays(30)) : $end;
    }

    private function remind(Cycle $cycle, array $times, string $amounts, Carbon $from, ?Carbon $to): void
    {
        foreach ($times as [$time, $what]) {
            Reminder::create(['cycle_id' => $cycle->id, 'title' => $cycle->name.': '.$what, 'details' => $amounts, 'time' => $time, 'repeat' => 'daily', 'starts_on' => $from, 'ends_on' => $to, 'source' => 'feeding']);
        }
    }

    public static function amount(float $v, string $unit = 'kg'): string
    {
        return $unit === 'kg' && $v < 1 ? round($v * 1000).' g' : rtrim(rtrim(number_format($v, $v < 10 ? 2 : 1), '0'), '.').' '.$unit;
    }
}
