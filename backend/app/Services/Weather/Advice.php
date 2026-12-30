<?php

namespace App\Services\Weather;

use App\Models\Cycle;
use App\Models\Task;
use App\Support\Access;
use App\Support\CurrentFarm;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Reads the forecast for what this farm keeps and grows: a board of good and bad days, what to do,
 * and jobs on the list that appear, move and go with the forecast.
 */
class Advice
{
    private const KIND = ['broilers' => 'birds', 'layers' => 'birds', 'roadrunners' => 'birds', 'turkeys' => 'birds', 'dairy' => 'cattle', 'beef' => 'cattle', 'goats' => 'small', 'sheep' => 'small', 'pigs' => 'pigs', 'rabbits' => 'rabbits', 'fish' => 'fish', 'bees' => 'bees'];

    /** Grown animals: [watch, act now] for the coldest hour of the night. */
    private const NIGHT = ['chicks' => [14, 9], 'birds' => [10, 5], 'cattle' => [3, -2], 'small' => [6, 1], 'pigs' => [10, 5], 'rabbits' => [5, 0]];

    public const WORDS = ['ok' => 'Good', 'heat' => 'Hot', 'cold' => 'Cold', 'wet' => 'Wet', 'frost' => 'Frost', 'disease' => 'Leaf disease', 'thirst' => 'Dry'];

    public const ICONS = ['ok' => 'check', 'heat' => 'heat', 'cold' => 'cold', 'wet' => 'rain', 'frost' => 'cold', 'disease' => 'leaf', 'thirst' => 'drop'];

    /** Some jobs are done the day before, and some once a week is enough. */
    private const BEFORE = ['cold', 'frost', 'wet'];

    private const WEEKLY = ['disease', 'wet', 'thirst'];

    private ?array $board = null;

    public function __construct(private Weather $weather, private CurrentFarm $at) {}

    /** Each part of the weather has its own switch in the customer's package. */
    private function may(string $part): bool
    {
        return $this->weather->on() && app(Access::class)->has("weather.{$part}");
    }

    /** What the farm keeps: one row for each running enterprise, or what was chosen at the start. */
    private function rows(): Collection
    {
        $running = Cycle::where('status', 'active')->get()->groupBy('enterprise');
        $rows = $running->map(function ($all, $e) {
            $young = in_array(self::KIND[$e] ?? '', ['birds'], true) ? $all->filter(fn ($c) => $c->age() < (config("weather.cold.{$e}.0") ?? 21)) : collect();

            return ['enterprise' => $e, 'cycles' => $all, 'young' => $young->isNotEmpty(), 'running' => true];
        });
        foreach ($rows->isEmpty() ? ($this->at->farm->enterprises ?? []) : [] as $e) {
            $rows[$e] = ['enterprise' => $e, 'cycles' => collect(), 'young' => false, 'running' => false];
        }

        return $rows->filter(fn ($r) => config("enterprises.types.{$r['enterprise']}"))->map(fn ($r) => $r + [
            'name' => $n = config("enterprises.types.{$r['enterprise']}.name"), 'icon' => config("enterprises.types.{$r['enterprise']}.icon"),
            'kind' => $r['young'] ? 'chicks' : (self::KIND[$r['enterprise']] ?? 'crops'), 'say' => $r['young'] ? 'young '.lcfirst($n) : lcfirst(trim(preg_replace('/\(.*\)/', '', $n))),
        ])->values();
    }

    /**
     * Every enterprise against every day.
     *
     * @return list<array{enterprise: string, name: string, icon: string, kind: string, days: list<array{date: Carbon, level: string, type: string, all: array<string, array{0: string, 1: string}>}>}>
     */
    public function board(): array
    {
        $f = $this->weather->forecast();
        if ($this->board !== null || ! $f) {
            return $this->board ?? [];
        }
        $wet = $this->wetLeaves($f);
        $out = [];
        foreach ($this->rows() as $r) {
            $days = [];
            foreach ($f->days as $i => $d) {
                $all = array_filter($r['kind'] === 'crops' ? $this->crop($r, $d, $wet[$i], $wet[$i - 1] ?? null) : $this->animal($r, $d, $f));
                // The gravest danger gives the day its colour.
                uasort($all, fn ($a, $b) => ($b[0] === 'critical') <=> ($a[0] === 'critical'));
                $days[] = ['date' => $d['date'], 'level' => $all ? reset($all)[0] : 'good', 'type' => $all ? array_key_first($all) : 'ok', 'all' => $all];
            }
            $out[] = $r + ['days' => $days];
        }

        return $this->board = $out;
    }

    private static function level(float $v, float $watch, float $act): ?string
    {
        // Works both ways: "act" lies above "watch" for heat and below it for cold.
        $up = $act > $watch;

        return ($up ? $v >= $act : $v <= $act) ? 'critical' : (($up ? $v >= $watch : $v <= $watch) ? 'warning' : null);
    }

    private function animal(array $r, array $d, Forecast $f): array
    {
        $out = [];
        $hours = array_filter($f->hours, fn ($h) => $h['at']->isSameDay($d['date']));
        if ($h = config("weather.heat.{$r['enterprise']}")) {
            $worst = $h[0] === 'temp' ? $d['max'] : max(array_map(fn ($x) => Agro::thi($x['temp'], $x['rh']), $hours) ?: [0]);
            $limit = $r['young'] ? [33, 36] : [$h[1], $h[2]];
            $out['heat'] = ($l = self::level($worst, ...$limit)) ? [$l, round($d['max']).' °C'] : null;
        }
        if ($n = self::NIGHT[$r['kind']] ?? null) {
            // Wet and windy nights feel colder.
            $feels = $d['min'] - ($d['rain'] >= 10 && $r['kind'] !== 'chicks' ? 3 : 0);
            $out['cold'] = $d['whole'] && ($l = self::level($feels, ...$n)) ? [$l, round($d['min']).' °C at night'] : null;
        }
        if ($r['kind'] === 'fish') {
            $mean = ($d['max'] + $d['min']) / 2;
            $out['cold'] = ($l = self::level($mean, 18, 15)) ? [$l, round($mean).' °C on average'] : null;
            $out['heat'] = ($l = self::level($d['max'], 33, 37)) ? [$l, round($d['max']).' °C'] : null;
        }
        if ($r['kind'] === 'bees') {
            $out['heat'] = ($l = self::level($d['max'], 35, 39)) ? [$l, round($d['max']).' °C'] : null;
        }
        $out['wet'] = ($l = self::level($d['rain'], 20, 50)) ? [$l, round($d['rain']).' mm of rain'] : null;

        return $out;
    }

    private function crop(array $r, array $d, array $wet, ?array $before): array
    {
        $c = config("weather.crops.{$r['enterprise']}");
        $blight = in_array($r['enterprise'], ['potatoes', 'tomatoes'], true);
        // Late blight: two days in a row above 10 °C at night with 6 damp hours. Other leaf diseases need longer.
        $sick = $before && ($blight ? $wet['hours'] >= 6 && $before['hours'] >= 6 && min($wet['min'], $before['min']) >= 10 : $wet['hours'] >= 12 && $before['hours'] >= 12 && $wet['mean'] >= 15 && $wet['mean'] <= 28);

        return [
            'frost' => $c && $d['whole'] && ($l = self::level($d['min'], $c[6] + 2, $c[6])) ? [$l, round($d['min']).' °C at night'] : null,
            'wet' => ($l = self::level($d['rain'], 30, 60)) ? [$l, round($d['rain']).' mm of rain'] : null,
            'heat' => ($l = self::level($d['max'], 35, 39)) ? [$l, round($d['max']).' °C'] : null,
            'disease' => $sick ? ['warning', round($wet['hours']).' damp hours'] : null,
        ];
    }

    private function wetLeaves(Forecast $f): array
    {
        return array_map(function ($d) use ($f) {
            $h = array_filter($f->hours, fn ($x) => $x['at']->isSameDay($d['date']));

            return ['hours' => array_sum(array_map(fn ($x) => $x['rh'] >= 90 ? $x['step'] : 0, $h)), 'min' => $d['min'], 'mean' => ($d['max'] + $d['min']) / 2];
        }, $f->days);
    }

    /** Dangers with their days joined: "Thursday to Saturday". */
    private function dangers(): array
    {
        $out = [];
        foreach ($this->board() as $r) {
            $open = [];
            foreach ($r['days'] as $i => $d) {
                foreach ($d['all'] as $type => [$level, $fact]) {
                    $k = $open[$type] ?? null;
                    // A spell that turns dangerous becomes a job of its own, on its own day.
                    if ($k !== null && $out[$k]['last'] === $i - 1 && ! ($level === 'critical' && $out[$k]['level'] !== 'critical')) {
                        $out[$k]['last'] = $i;
                        $out[$k]['to'] = $d['date'];
                        continue;
                    }
                    $out[] = ['row' => $r, 'type' => $type, 'level' => $level, 'fact' => $fact, 'from' => $d['date'], 'to' => $d['date'], 'last' => $i];
                    $open[$type] = array_key_last($out);
                }
            }
        }

        return $out;
    }

    public static function day(Carbon $d): string
    {
        return $d->isToday() ? 'today' : ($d->isTomorrow() ? 'tomorrow' : ($d->diffInDays(today(), true) < 7 ? $d->format('l') : $d->format('l j F')));
    }

    /** The jobs the forecast asks for. Each has a key, so it is written once and can be taken back. */
    public function jobs(): array
    {
        $out = [];
        foreach ($this->dangers() as $x) {
            ['row' => $r, 'type' => $type] = $x;
            $t = config("weather_jobs.{$type}.{$r['kind']}");
            if (! $t || ! $r['running']) {
                continue;
            }
            $due = in_array($type, self::BEFORE, true) ? $x['from']->copy()->subDay() : $x['from']->copy();
            $due = $due->max(today());
            $span = $x['from']->isSameDay($x['to']) ? self::day($x['from']) : self::day($x['from']).' to '.self::day($x['to']);
            $fact = ucfirst($span).': '.$x['fact'].($x['from']->isSameDay($x['to']) ? '' : ' on the first day').'.';
            $out[] = $this->job($r, $type, $t, $fact, $due, $x['level']);
        }
        foreach ($this->watering() as $w) {
            if ($w['give'] >= 10 && $w['row']['running']) {
                $fact = 'It will use '.round($w['use']).' mm in the next 7 days, and about '.round($w['rain']).' mm of useful rain is coming. Give about '.round($w['give']).' mm. That is '.round($w['give']).' litres on each square metre'.($w['litres'] ? ', or '.number_format($w['litres']).' litres for your '.(float) $w['hectares'].' ha' : '').'.';
                $out[] = $this->job($w['row'], 'thirst', config('weather_jobs.thirst.crops'), $fact, today(), 'warning');
            }
        }
        // One job for each key. Where two days ask for the same, the graver one speaks.
        usort($out, fn ($a, $b) => $a['level'] <=> $b['level']);
        $out = array_values(array_column(array_reverse($out), null, 'key'));
        usort($out, fn ($a, $b) => [$a['due']->toDateString(), $a['level']] <=> [$b['due']->toDateString(), $b['level']]);

        return $out;
    }

    private function job(array $r, string $type, array $t, string $fact, Carbon $due, string $level): array
    {
        $fill = ['name' => $r['say'], 'fact' => $fact];
        $title = __($t[0], $fill);
        return ['key' => "{$type}:{$r['enterprise']}:".(in_array($type, self::WEEKLY, true) ? $due->format('o-W') : $due->toDateString()), 'type' => $type, 'level' => $level, 'enterprise' => $r['enterprise'], 'icon' => self::ICONS[$type],
            'title' => $title, 'why' => trim(__($t[1], $fill)), 'steps' => $t[2], 'due' => $due, 'cycle_id' => $r['cycles']->count() === 1 ? $r['cycles']->first()->id : null];
    }

    /**
     * Brings the job list in line with the forecast: new dangers are added, changed ones are rewritten,
     * and what is no longer coming is taken away. A job that was ticked is never asked for twice.
     */
    public function sync(): void
    {
        $open = Task::whereNotNull('weather_key')->whereNull('completed_at')->get()->keyBy('weather_key');
        if (! $this->may('jobs')) {
            $open->each->delete();

            return;
        }
        if (! $this->weather->forecast()) {
            // Without a forecast we do not know better, but yesterday's weather is over.
            $open->filter(fn ($t) => $t->due_on->lt(today()))->each->delete();

            return;
        }
        app(Access::class)->without(function () use ($open) {
            $jobs = collect($this->jobs())->keyBy('key');
            $open->reject(fn ($t) => isset($jobs[$t->weather_key]))->each->delete();
            $done = Task::whereIn('weather_key', $jobs->keys())->whereNotNull('completed_at')->pluck('weather_key')->flip();
            foreach ($jobs as $key => $j) {
                if (isset($done[$key])) {
                    continue;
                }
                $data = ['title' => $j['title'], 'instructions' => implode("\n", [$j['why'], ...$j['steps']]), 'due_on' => $j['due'], 'priority' => $j['level'] === 'critical' ? 'high' : 'normal', 'cycle_id' => $j['cycle_id']];
                isset($open[$key]) ? $open[$key]->update($data) : Task::create($data + ['weather_key' => $key]);
            }
        });
    }

    /** Water for each crop in the next seven days: what it will use, less what the soil holds and the rain brings. */
    public function watering(): array
    {
        $f = $this->may('water') ? $this->weather->forecast() : null;
        if (! $f) {
            return [];
        }
        $h = $this->weather->history();
        $days = array_slice(array_values(array_filter($f->days, fn ($d) => $d['whole'])), 0, 7);
        $out = [];
        foreach ($this->rows()->where('kind', 'crops') as $r) {
            $c = config("weather.crops.{$r['enterprise']}");
            $len = config("enterprises.types.{$r['enterprise']}.days");
            foreach ($r['cycles'] as $cycle) {
                $age = (int) $cycle->started_on->diffInDays(today(), false);
                if (! $c || $age < 0 || ($len && $age > $len + 14)) {
                    continue;
                }
                $use = $rain = 0;
                foreach ($days as $i => $d) {
                    $use += Agro::factor($c, $age + $i + 1, $len) * $d['et0'];
                    $rain += $d['rain'] < 3 ? 0 : min(40, $d['rain']) * 0.8; // a light shower dries off the leaves
                }
                $held = 0;
                if ($h && $h->end->gt(today()->subDays(8))) {
                    $past = array_map(fn ($m, $e) => $m * 0.8 - Agro::factor($c, $age, $len) * $e, $h->last('rain', 10), $h->last('et0', 10));
                    $held = max(0, min($c[4] * config('weather.soil') * min($c[3], 0.6), array_sum($past)));
                }
                $give = max(0, $use - $rain - $held);
                $out[] = ['row' => ['cycles' => collect([$cycle]), 'say' => lcfirst($cycle->name)] + $r, 'cycle' => $cycle, 'use' => $use, 'rain' => $rain, 'held' => $held, 'give' => $give, 'hectares' => $cycle->hectares, 'litres' => $cycle->hectares ? round($give * 10000 * $cycle->hectares, -2) : null];
            }
        }

        return $out;
    }

    /** Chances rather than dangers: when to spray, feed, plant, dry and harvest. */
    public function chances(): array
    {
        $f = $this->may('water') ? $this->weather->forecast() : null;
        $rows = $this->rows();
        if (! $f || $rows->isEmpty()) {
            return [];
        }
        $out = [];
        $crops = $rows->where('kind', 'crops');
        $names = $crops->pluck('say')->join(', ', ' and ');
        $add = function (string $icon, string $title, string $why) use (&$out) {
            $out[] = compact('icon', 'title', 'why');
        };
        if ($crops->isNotEmpty()) {
            $w = $f->spray();
            $add('drop', $w ? 'Best time to spray: '.self::block($w[0]) : 'Not good for spraying in the next two days', $w ? 'The wind is light and it stays dry afterwards.'.(isset($w[1]) ? ' Next: '.self::block($w[1]).'.' : '') : 'It is too windy, too hot, too damp or too wet. Spray would drift or wash off, and you lose your money.');
            $whole = array_values(array_filter($f->days, fn ($d) => $d['whole']));
            $soft = collect($whole)->first(fn ($d) => $d['rain'] >= 5 && $d['rain'] <= 20);
            $hard = collect($whole)->take(3)->first(fn ($d) => $d['rain'] >= 25);
            if ($hard) {
                $add('alert', 'Keep fertiliser in the bag until '.self::day($hard['date']).' has passed', round($hard['rain']).' mm of rain would wash it out of reach of the roots.');
            } elseif ($soft && $soft['date']->lt(today()->addDays(6))) {
                $add('sprout', 'Good day for top dressing: '.self::day($soft['date']->copy()->subDay()), 'About '.round($soft['rain']).' mm of rain the day after takes the fertiliser down to the roots of your '.$names.'.');
            }
            for ($i = $run = 0; $i < count($whole); $i++) {
                $run = $whole[$i]['rain'] < 1 ? $run + 1 : 0;
                if ($run === 3) {
                    $add('sun', 'Three dry days from '.self::day($whole[$i - 2]['date']), 'Use them to weed, harvest and dry your crop. Weeds pulled in the sun do not grow back.');
                    break;
                }
            }
        }
        $h = $this->weather->history();
        if ($h && ($rains = $h->rains()) && today()->between($rains['early']->copy()->subDays(15), $rains['late']->copy()->addDays(20))) {
            $sum = $f->rain(3, 1);
            $grain = array_intersect($this->at->farm->enterprises ?? [], ['maize', 'soybeans', 'groundnuts', 'sorghum', 'cotton', 'sugar_beans']);
            if ($sum >= 25 && $grain && ! $crops->whereIn('enterprise', $grain)->count()) {
                $add('sprout', 'Planting rain is on its way', round($sum).' mm in the next three days. Have seed and fertiliser at the field, and plant within three days after it.');
            }
        }

        return $out;
    }

    public static function block(array $b): string
    {
        return self::day($b['from']).' '.$b['from']->format('H:i').' to '.$b['to']->format('H:i');
    }

    /** One line for a spray, dip or fertiliser job on a given day, or null when there is nothing to say. */
    public function hint(?string $kind, Carbon $due): ?string
    {
        $f = in_array($kind, ['spray', 'dip', 'fertiliser'], true) && $this->may('water') ? $this->weather->forecast() : null;
        $day = $due->copy()->max(today());
        $d = $f ? collect($f->days)->first(fn ($x) => $x['date']->isSameDay($day)) : null;
        if (! $d) {
            return null;
        }
        if ($kind === 'spray' && $f->hourlyUntil()?->gt($day->copy()->setTime(17, 0))) {
            $all = collect($f->spray());
            $now = $all->first(fn ($b) => $b['from']->isSameDay($day));
            $next = $all->first(fn ($b) => $b['from']->gt($day->copy()->endOfDay()));

            return $now ? 'Best time: '.self::block($now).'.' : 'Not good weather for spraying '.self::day($day).'.'.($next ? ' Better: '.self::block($next).'.' : ' Wait for a dry, calm morning.');
        }
        $dry = collect($f->days)->first(fn ($x) => $x['date']->gt($day) && $x['rain'] < 2);
        if ($kind === 'fertiliser') {
            return $d['rain'] >= 25 ? round($d['rain']).' mm of rain is coming. Wait, or it washes away.' : ($d['rain'] >= 3 ? 'Good day: light rain will take it down to the roots.' : ($d['rain'] < 1 ? 'No rain that day. Water it in.' : null));
        }

        return $d['rain'] >= ($kind === 'dip' ? 5 : 2) ? 'Rain is likely '.self::day($day).' and washes it off.'.($dry ? ' Better: '.self::day($dry['date']).'.' : '') : null;
    }

    /** The weather for the insights page and Today, in the same form as every other insight. */
    public function insights(): array
    {
        $out = [];
        foreach (collect($this->jobs())->sortBy('level')->unique(fn ($j) => $j['type'].$j['enterprise'])->take(6) as $j) {
            $out[] = ['level' => $j['level'], 'title' => $j['title'], 'why' => $j['why'], 'do' => $j['steps'][0]];
        }
        foreach (array_slice($this->chances(), 0, 2) as $c) {
            $out[] = ['level' => 'info', 'title' => $c['title'], 'why' => $c['why'], 'do' => 'Plan your week around it.'];
        }

        return $out;
    }

    /** One sentence for the top of the page. */
    public function headline(): string
    {
        $f = $this->weather->forecast();
        if (! $f) {
            return '';
        }
        $worst = collect($this->jobs())->sortBy(fn ($j) => [$j['level'] === 'critical' ? 0 : 1, $j['due']->toDateString()])->first();
        if ($worst) {
            return $worst['title'].($worst['due']->isToday() ? '.' : ', '.self::day($worst['due']).'.');
        }
        $rain = $f->rain(3);

        return $rain >= 10 ? 'About '.round($rain).' mm of rain in the next three days. Nothing here is in danger.' : 'Good farming weather. Nothing here is in danger from it.';
    }

    /** Fields that are growing: the yield to expect on rain alone. */
    public function outlook(): array
    {
        $h = $this->may('plant') ? $this->weather->history() : null;
        $out = [];
        foreach ($h ? Cycle::where('status', 'active')->get() : [] as $c) {
            $crop = config("weather.crops.{$c->enterprise}");
            $days = $c->definition()['days'] ?? null;
            $full = $c->target_yield ?: ($c->definition()['target_yield_ha'] ?? 0) * (float) $c->hectares;
            $age = (int) $c->started_on->diffInDays(today(), false);
            if (! $crop || ! $crop[5] || ! $days || ! $full || $age < 0 || $age >= $days || ! ($o = $h->outlook($crop, $c->started_on, $days, $this->weather->forecast()))) {
                continue;
            }
            $out[] = ['cycle' => $c, 'full' => $full, 'price' => $c->target_price] + array_map(fn ($s) => round($s * $full, -1), $o);
        }

        return $out;
    }

    /** Every planting date for a crop, kept for a week because it reads twenty years of days. */
    private function dates(string $enterprise): ?array
    {
        $h = $this->may('plant') ? $this->weather->history() : null;
        $crop = config("weather.crops.{$enterprise}");
        $days = config("enterprises.types.{$enterprise}.days");
        if (! $h || ! $crop || ! $days) {
            return null;
        }

        return cache()->remember('plant-dates:'.$this->at->farm->weather_key.":{$enterprise}:".$h->end->format('o-W'), now()->addWeek(), fn () => $h->planting($crop, $days));
    }

    /** Months the law or the authorities allow, or null when there is no such rule. */
    public function official(string $enterprise): ?array
    {
        return config('weather.season.'.($this->at->farm->country ?: 'ZW').'.'.$enterprise);
    }

    private function pick(string $enterprise, array $all, \Closure $score, float $near): array
    {
        $only = $this->official($enterprise);
        $all = array_map(fn ($x) => $x + ['score' => $only && ! in_array($x['month'], $only, true) ? 0 : max(0, $score($x))], $all);
        $best = collect($all)->sortByDesc('score')->first();

        return ['dates' => $all, 'best' => $best, 'good' => $best ? array_values(array_filter($all, fn ($x) => $x['score'] > 0 && $x['score'] >= $best['score'] * $near)) : []];
    }

    /** Planting on rain alone: a normal year and a bad year together. A date with frost risk is no bargain. */
    public function planting(string $enterprise): ?array
    {
        $all = in_array($enterprise, self::plantable(), true) ? $this->dates($enterprise) : null;

        return $all === null ? null : $this->pick($enterprise, $all, fn ($x) => $x['share'] * 0.6 + $x['bad'] * 0.4 - $x['frost'] * 0.5, 0.93);
    }

    /** Planting with watering: the right warmth, no frost and dry leaves decide. Each date also carries the water to give. */
    public function watered(string $enterprise): ?array
    {
        $w = config("weather.warmth.{$enterprise}");
        $all = $w ? $this->dates($enterprise) : null;
        if ($all === null) {
            return null;
        }
        $weeks = config("enterprises.types.{$enterprise}.days") / 7;
        $warm = fn (float $t) => $t < $w[1] ? ($t - $w[0]) / ($w[1] - $w[0]) : ($t > $w[2] ? ($w[3] - $t) / ($w[3] - $w[2]) : 1);

        // Water costs money, so of two dates that suit the crop, the one that needs less wins.
        return $this->pick($enterprise, array_map(fn ($x) => $x + ['week' => $x['water'] / $weeks], $all), fn ($x) => max(0, min(1, $warm($x['mean']))) * (1 - $w[4] * $x['wet']) - $x['frost'] * 0.6 - $x['water'] / 4500, 0.95);
    }

    /** Crops with a season: these can be planned. */
    public static function growable(): array
    {
        return array_keys(config('weather.warmth'));
    }

    /** Crops that farmers here also grow on rain alone. */
    public static function plantable(): array
    {
        return array_keys(array_filter(config('weather.crops'), fn ($c, $k) => $c[5] && config("enterprises.types.{$k}.days"), ARRAY_FILTER_USE_BOTH));
    }

    public function names(): array
    {
        return $this->rows()->pluck('enterprise')->all();
    }
}
