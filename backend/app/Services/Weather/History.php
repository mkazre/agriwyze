<?php

namespace App\Services\Weather;

use Illuminate\Support\Carbon;

/** Twenty years of days at one place: what is normal, when the rains start, and what a crop can expect. */
class History
{
    public Carbon $start;

    public Carbon $end;

    private int $n;

    private ?int $firstMonth = null;

    public function __construct(private array $d)
    {
        $this->start = Carbon::parse($d['start']);
        $this->n = count($d['rain']);
        $this->end = $this->start->copy()->addDays($this->n - 1);
    }

    /** Packs the service's answer into four short lists. */
    public static function pack(array $raw): ?array
    {
        $p = $raw['properties']['parameter'] ?? [];
        [$lon, $lat, $alt] = ($raw['geometry']['coordinates'] ?? []) + [0, 0, 1000];
        $dates = array_keys($p['PRECTOTCORR'] ?? []);
        $bad = fn ($v) => $v === null || $v <= -900;
        while ($dates && ($bad($p['PRECTOTCORR'][end($dates)]) || $bad($p['T2M_MAX'][end($dates)] ?? null))) {
            array_pop($dates); // the newest days are not measured yet
        }
        if (count($dates) < 800) {
            return null;
        }
        $out = ['start' => Carbon::createFromFormat('!Ymd', (string) $dates[0])->toDateString(), 'rain' => [], 'et0' => [], 'max' => [], 'min' => []];
        $was = ['T2M_MAX' => 26, 'T2M_MIN' => 13, 'RH2M' => 60, 'WS2M' => 2];
        foreach ($dates as $k) {
            foreach ($was as $f => $v) {
                $was[$f] = $bad($p[$f][$k] ?? null) ? $v : $p[$f][$k];
            }
            [$max, $min] = [max($was['T2M_MAX'], $was['T2M_MIN']), $was['T2M_MIN']];
            $day = Carbon::createFromFormat('!Ymd', (string) $k)->dayOfYear;
            $rs = $p['ALLSKY_SFC_SW_DWN'][$k] ?? null;
            $rs = $bad($rs) ? 0.16 * sqrt($max - $min) * Agro::sun($lat, $day) : $rs;
            $ea = $was['RH2M'] / 100 * (Agro::vapour($max) + Agro::vapour($min)) / 2;
            $out['rain'][] = $bad($p['PRECTOTCORR'][$k]) ? 0 : round($p['PRECTOTCORR'][$k], 1);
            $out['et0'][] = round(Agro::et0($max, $min, $ea, $was['WS2M'], $rs, (float) $alt, $lat, $day), 1);
            $out['max'][] = round($max, 1);
            $out['min'][] = round($min, 1);
        }

        return $out;
    }

    private function at(Carbon $day): int
    {
        return (int) round($this->start->diffInDays($day->copy()->startOfDay(), false));
    }

    /** One of the lists between two days, or null when we do not have all of it. */
    public function slice(string $what, Carbon $from, int $days): ?array
    {
        $i = $this->at($from);

        return $i < 0 || $i + $days > $this->n ? null : array_slice($this->d[$what], $i, $days);
    }

    public function last(string $what, int $days): array
    {
        return array_slice($this->d[$what], -$days);
    }

    /** Usual rain and warmth of each month. */
    public function months(): array
    {
        $m = array_fill(1, 12, ['rain' => 0, 'max' => 0, 'min' => 0, 'wet' => 0, 'n' => 0]);
        $c = $this->start->copy();
        for ($i = 0; $i < $this->n; $i++, $c->addDay()) {
            $x = &$m[$c->month];
            $x['rain'] += $this->d['rain'][$i];
            $x['max'] += $this->d['max'][$i];
            $x['min'] += $this->d['min'][$i];
            $x['wet'] += $this->d['rain'][$i] >= 1 ? 1 : 0;
            $x['n']++;
            unset($x);
        }
        foreach ($m as $k => $x) {
            $len = Carbon::create(2026, $k, 1)->daysInMonth;
            $n = max(1, $x['n']);
            $m[$k] = ['rain' => $x['rain'] / $n * $len, 'max' => $x['max'] / $n, 'min' => $x['min'] / $n, 'wet' => $x['wet'] / $n * $len];
        }

        return $m;
    }

    /** A rain year starts in the heart of the dry months, wherever the farm is. Near months count most. */
    public function firstMonth(): int
    {
        if ($this->firstMonth) {
            return $this->firstMonth;
        }
        $m = array_column($this->months(), 'rain');
        $sums = array_map(fn ($i) => array_sum(array_map(fn ($d) => $m[($i + $d + 12) % 12] * (4 - abs($d)), range(-3, 3))), range(0, 11));

        return $this->firstMonth = array_search(min($sums), $sums) + 1;
    }

    private function yearStart(Carbon $day): Carbon
    {
        $s = Carbon::create($day->year, $this->firstMonth(), 1);

        return $s->gt($day) ? $s->subYear() : $s;
    }

    /** Rain of this rain year so far, against the same days in other years. */
    public function soFar(): array
    {
        $from = $this->yearStart($this->end);
        $days = (int) $from->diffInDays($this->end) + 1;
        $all = [];
        for ($y = 1; $y <= 25; $y++) {
            $r = $this->slice('rain', $from->copy()->subYears($y), $days);
            $r === null || $all[] = array_sum($r);
        }
        $now = array_sum($this->slice('rain', $from, $days) ?? []);
        $usual = $all ? array_sum($all) / count($all) : 0;

        return ['from' => $from, 'to' => $this->end, 'mm' => $now, 'usual' => $usual, 'percent' => $usual > 0 ? (int) round($now / $usual * 100) : null];
    }

    /** Usual and actual rain by month, for the chart. */
    public function chart(): array
    {
        $usual = $this->months();
        $from = $this->yearStart($this->end);
        $out = [];
        for ($i = 0; $i < 12; $i++) {
            $m = $from->copy()->addMonths($i);
            $days = min($m->daysInMonth, $m->gt($this->end) ? 0 : (int) $m->diffInDays($this->end) + 1);
            $out[] = ['label' => $m->format('M'), 'usual' => round($usual[$m->month]['rain']), 'now' => $days ? round(array_sum($this->slice('rain', $m, $days) ?? [])) : null];
        }

        return $out;
    }

    /** The day the planting rains came in one rain year: 25 mm in 3 days, and no 10 dry days in the month after. */
    private function onset(Carbon $from): ?int
    {
        $r = $this->slice('rain', $from, 270);
        if (! $r) {
            return null;
        }
        for ($i = 0; $i < 235; $i++) {
            if ($r[$i] + $r[$i + 1] + $r[$i + 2] >= 25 && $r[$i] >= 1 && self::longestDry(array_slice($r, $i + 3, 30)) < 10) {
                return $i;
            }
        }

        return null;
    }

    private static function longestDry(array $rain): int
    {
        $best = $run = 0;
        foreach ($rain as $x) {
            $run = $x < 1 ? $run + 1 : 0;
            $best = max($best, $run);
        }

        return $best;
    }

    /** @return ?array{early: Carbon, usual: Carbon, late: Carbon} this rain year's dates */
    public function rains(): ?array
    {
        $from = $this->yearStart($this->end);
        $all = [];
        for ($y = 1; $y <= 25; $y++) {
            $i = $this->onset($from->copy()->subYears($y));
            $i === null || $all[] = $i;
        }
        if (count($all) < 8) {
            return null;
        }
        sort($all);
        $at = fn (float $q) => $from->copy()->addDays($all[(int) floor((count($all) - 1) * $q)]);

        return ['early' => $at(0.2), 'usual' => $at(0.5), 'late' => $at(0.8)];
    }

    /** In how many of ten years the next 30 days held ten dry days in a row. */
    public function dryRisk(Carbon $from): ?int
    {
        $hit = $n = 0;
        for ($y = 1; $y <= 25; $y++) {
            if ($r = $this->slice('rain', $from->copy()->subYears($y), 30)) {
                $n++;
                $hit += self::longestDry($r) >= 10 ? 1 : 0;
            }
        }

        return $n ? (int) round($hit / $n * 10) : null;
    }

    /** For each planting date in the year: the yield to expect on rain alone, a bad year, the water to add, and frost. */
    public function planting(array $crop, int $days): array
    {
        $out = [];
        for ($m = 1; $m <= 12; $m++) {
            foreach ([1, 11, 21] as $day) {
                $share = $water = $heat = [];
                $wet = 0;
                $frost = 0;
                for ($y = $this->start->year; $y <= $this->end->year; $y++) {
                    $from = Carbon::create($y, $m, $day);
                    $rain = $this->slice('rain', $from, $days);
                    if (! $rain) {
                        continue;
                    }
                    $s = Agro::season($crop, $days, $rain, $this->slice('et0', $from, $days));
                    $share[] = $s['share'];
                    $water[] = $s['water'];
                    $heat[] = (array_sum($this->slice('max', $from, $days)) + array_sum($this->slice('min', $from, $days))) / $days / 2;
                    $wet += count(array_filter($rain, fn ($x) => $x >= 1)) / $days;
                    $frost += min($this->slice('min', $from, $days)) <= $crop[6] ? 1 : 0;
                }
                if (count($share) < 5) {
                    continue;
                }
                sort($share);
                $n = count($share);
                $out[] = ['month' => $m, 'day' => $day, 'share' => $share[intdiv($n, 2)], 'bad' => $share[(int) floor(($n - 1) * 0.2)], 'good' => $share[(int) floor(($n - 1) * 0.8)],
                    'fail' => count(array_filter($share, fn ($x) => $x < 0.4)) / $n, 'water' => array_sum($water) / $n, 'frost' => $frost / $n, 'mean' => array_sum($heat) / $n, 'wet' => $wet / $n];
            }
        }

        return $out;
    }

    /** A crop that is already in the ground: the rain it had, the forecast, then each past year in turn. */
    public function outlook(array $crop, Carbon $planted, int $days, ?Forecast $f): ?array
    {
        $known = max(0, min($days, (int) round($planted->copy()->startOfDay()->diffInDays($this->end, false)) + 1));
        $had = ['rain' => [], 'et0' => []];
        if ($known) {
            $had = ['rain' => $this->slice('rain', $planted, $known), 'et0' => $this->slice('et0', $planted, $known)];
            if (! $had['rain']) {
                return null;
            }
        }
        $soon = [];
        foreach ($f->days ?? [] as $x) {
            if ($x['whole']) {
                $soon[(int) round($planted->copy()->startOfDay()->diffInDays($x['date'], false))] = $x;
            }
        }
        $all = [];
        for ($y = 1; $y <= 25; $y++) {
            $from = $planted->copy()->subYears($y);
            $rain = $this->slice('rain', $from, $days);
            if (! $rain) {
                continue;
            }
            $et0 = $this->slice('et0', $from, $days);
            for ($i = 0; $i < $days; $i++) {
                if ($i < $known) {
                    [$rain[$i], $et0[$i]] = [$had['rain'][$i], $had['et0'][$i]];
                } elseif (isset($soon[$i])) {
                    [$rain[$i], $et0[$i]] = [$soon[$i]['rain'], $soon[$i]['et0']];
                }
            }
            $all[] = Agro::season($crop, $days, $rain, $et0)['share'];
        }
        if (count($all) < 5) {
            return null;
        }
        sort($all);
        $n = count($all);

        return ['bad' => $all[(int) floor(($n - 1) * 0.2)], 'share' => $all[intdiv($n, 2)], 'good' => $all[(int) floor(($n - 1) * 0.8)]];
    }
}
