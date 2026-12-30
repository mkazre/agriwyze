<?php

namespace App\Services\Live;

use App\Models\Cycle;
use App\Support\CurrentFarm;

/** What the soil map of Africa says about a spot, and the lime and plant food that follow from it. */
class Soil
{
    public static function key(array $spot): string
    {
        return sprintf('soil:%.4f,%.4f', $spot['lat'], $spot['lon']);
    }

    public function keys(): array
    {
        return array_map(self::key(...), Live::spots());
    }

    public function fetch(string $arg): array
    {
        [$lat, $lon] = array_map('floatval', explode(',', $arg));
        $layers = config('live.soil.layers');
        $files = Cog::open(array_map(fn ($l) => sprintf(config('live.soil.url'), $l[0]), $layers));
        [$x, $y] = Cog::at($files['ph'], ...Cog::mercator($lat, $lon));
        if (! Cog::holds($files['ph'], $x - 1, $y - 1, 3, 3)) {
            return ['none' => true];
        }
        // The middle of nine squares of 30 metres: one odd square, such as a road, does not decide.
        $out = [];
        foreach (Cog::window($files, $x - 1, $y - 1, 3, 3) as $k => $bands) {
            $mid = function (int $b) use ($bands) {
                $v = array_values(array_filter(array_merge(...$bands[$b]), fn ($n) => $n !== 255));
                sort($v);

                return $v ? $v[intdiv(count($v), 2)] : null;
            };
            $v = $mid(0);
            if ($k === 'texture') {
                $all = array_filter(array_merge(...$bands[0]), fn ($n) => $n > 0 && $n <= 12);
                $out[$k] = $all ? array_search(max($count = array_count_values($all)), $count, true) : null;
            } elseif ($v !== null) {
                $spread = count($bands) === 4 ? $mid(2) ?? 0 : $mid(1) ?? 0;
                $real = fn (float $n) => round(match ($layers[$k][1]) { 'tenth' => $n / 10, 'log' => expm1(max(0, $n) / 10), 'log100' => expm1(max(0, $n) / 100), default => max(0, $n) }, 2);
                $out[$k] = [$real($v), $real($v - $spread), $real($v + $spread)];
            }
        }

        return isset($out['ph']) ? $out : ['none' => true];
    }

    private static function phWord(float $ph): array
    {
        return match (true) {
            $ph < 5.0 => ['critical', 'Very acid'], $ph < 5.5 => ['warning', 'Acid'], $ph < 6.0 => ['good', 'A little acid'], $ph <= 7.3 => ['good', 'Good for most crops'], $ph <= 8.0 => ['warning', 'A little chalky'], default => ['critical', 'Very chalky'],
        };
    }

    /** Lime for one crop: tonnes a hectare now, and in all. */
    public static function lime(array $d, string $crop): array
    {
        $want = config("live.soil.ph.{$crop}", 6.0);
        foreach (config('live.soil.lime') as [$clay, $each, $most]) {
            if (($d['clay'][0] ?? 25) <= $clay) {
                break;
            }
        }
        $all = $want - $d['ph'][0] >= 0.3 ? round(($want - $d['ph'][0]) * $each * 2) / 2 : 0.0;

        return ['want' => $want, 'all' => $all, 'now' => min($most, $all)];
    }

    /** Crops on this spot, or all the farm grows. */
    private static function crops(array $spot): array
    {
        $on = Cycle::where('status', 'active')->when($spot['id'], fn ($q) => $q->where('plot_id', $spot['id']))->pluck('enterprise')->all();
        $all = $on ?: array_merge(Cycle::where('status', 'active')->pluck('enterprise')->all(), app(CurrentFarm::class)->farm->enterprises ?? []);
        $crops = array_values(array_unique(array_filter($all, fn ($e) => config("enterprises.types.{$e}.engine") === 'crop')));

        return $crops ?: ['maize'];
    }

    public static function weight(float $t): string
    {
        return $t >= 1 ? rtrim(rtrim(number_format($t, 1), '0'), '.').' tonnes' : number_format($t * 1000).' kg';
    }

    public function page(array $q): array
    {
        $spots = Live::spots();
        $spot = collect($spots)->firstWhere('id', (int) ($q['plot'] ?? -1)) ?? $spots[0] ?? null;
        $out = ['title' => 'Soil and lime', 'intro' => 'What the soil map says about your land: how acid it is, what food it is short of, and what to do about it.', 'spots' => $spots, 'spot' => $spot, 'blocks' => []];
        $d = $spot ? Live::get(self::key($spot)) : null;
        if (! $d) {
            return $out;
        }
        if (isset($d['none'])) {
            $out['blocks'][] = ['type' => 'note', 'level' => 'warning', 'title' => 'The soil map does not cover this spot', 'text' => 'It covers the farmland of Africa. Water, rock and towns are left out. Move the pin to the middle of your field.'];

            return $out;
        }
        [$level, $word] = self::phWord($d['ph'][0]);
        $crops = self::crops($spot);
        $name = fn ($c) => config("enterprises.types.{$c}.name");
        $out['blocks'][] = ['type' => 'stats', 'items' => array_values(array_filter([
            ['label' => 'Acidity (pH)', 'value' => (string) round($d['ph'][0], 1), 'hint' => $word.'. Likely between '.round($d['ph'][1], 1).' and '.round($d['ph'][2], 1), 'level' => $level],
            ($d['texture'] ?? null) ? ['label' => 'Kind of soil', 'value' => config('live.soil.textures')[$d['texture']], 'hint' => round($d['clay'][0] ?? 0).'% clay, '.round($d['sand'][0] ?? 0).'% sand', 'level' => null] : null,
            isset($d['depth']) ? ['label' => 'Depth to rock', 'value' => $d['depth'][0] >= 190 ? 'Over 2 m' : round($d['depth'][0]).' cm', 'hint' => $d['depth'][0] < 60 ? 'Shallow: roots dry out soon' : 'Deep enough for most roots', 'level' => $d['depth'][0] < 60 ? 'warning' : null] : null,
        ]))];

        $rows = [];
        $lime = false;
        foreach ($crops as $c) {
            $l = self::lime($d, $c);
            if ($c === 'blueberry' && $d['ph'][0] > 5.5) {
                $rows[] = ['title' => $name($c), 'text' => 'Blueberries want acid soil, near pH 4.8. Do not lime. Grow them in pots or beds with acid bark, or ask us about sulphur.', 'value' => 'No lime', 'level' => 'warning'];
            } elseif ($l['now'] > 0) {
                $lime = true;
                $ha = $spot['ha'];
                $rows[] = ['title' => $name($c), 'text' => 'Give '.self::weight($l['now']).' a hectare now, which is '.round($l['now'] * 10, 1).' kg on a bed of 10 by 10 metres.'.($ha ? " For your {$ha} ha: about ".self::weight($l['now'] * $ha).', or '.number_format(ceil($l['now'] * $ha * 20)).' bags of 50 kg.' : '')
                    .($l['all'] > $l['now'] ? ' In all it needs '.self::weight($l['all']).' a hectare. Give the rest next year, after a new test.' : ''), 'value' => 'Lime', 'level' => 'warning'];
            } else {
                $rows[] = ['title' => $name($c), 'text' => $d['ph'][0] > 7.5 ? 'Do not lime. In chalky soil zinc and iron run short, so watch for pale young leaves.' : "It likes a pH near {$l['want']}. Your soil is close enough.", 'value' => 'No lime', 'level' => 'good'];
            }
        }
        $out['blocks'][] = ['type' => 'list', 'title' => 'Lime for what you grow', 'icon' => 'sprout', 'rows' => $rows];

        $food = [];
        foreach (config('live.soil.food') as $k => [$n, $unit, $low, $good, $do]) {
            if (isset($d[$k])) {
                $v = $d[$k][0];
                $is = $v < $low ? 'Low' : ($v < $good ? 'Fair' : 'Good');
                $food[] = ['title' => $n, 'text' => ($is === 'Low' ? $do.' ' : '').'About '.($v < 10 ? round($v, 1) : round($v))." {$unit}.", 'value' => $is, 'level' => ['Low' => 'warning', 'Fair' => null, 'Good' => 'good'][$is]];
            }
        }
        usort($food, fn ($a, $b) => ($b['value'] === 'Low') <=> ($a['value'] === 'Low'));
        $out['blocks'][] = ['type' => 'list', 'title' => 'Plant food in the soil', 'icon' => 'leaf', 'rows' => $food];
        $out['blocks'][] = ['type' => 'steps', 'title' => 'Do this next', 'items' => array_values(array_filter([
            'Take a spade of soil from 10 places in the field, 20 cm deep. Mix them in a clean bucket and send half a kilogram to a soil laboratory. It costs far less than lime or fertiliser put in the wrong place.',
            $lime ? 'Lime two to three months before you plant, on dry ground. Spread it evenly and dig or plough it in 20 cm deep.' : null,
            $lime ? (($d['mg'][0] ?? 999) < config('live.soil.food.mg')[2] ? 'Buy dolomitic lime, because your soil is also low in magnesium.' : 'Any farm lime will do. Finer lime works sooner.') : null,
            $lime ? 'Never mix lime with fertiliser or fresh manure. You lose the nitrogen. Leave three weeks between them.' : null,
            'Test again every three years.',
        ]))];
        $out['blocks'][] = ['type' => 'note', 'level' => null, 'title' => 'This is an estimate', 'text' => 'It comes from a map made from soil samples and satellite pictures, in squares of 30 metres. Fields that were limed or fertilised differ. Use it to plan, and a soil test to decide. Some laboratories measure pH in a way that reads half a point lower or more, so go by the advice on their report.'];

        return $out;
    }

    public function findings(): array
    {
        $out = [];
        foreach (Live::spots() as $s) {
            $d = Live::get(self::key($s));
            if (! $d || isset($d['none']) || $d['ph'][0] >= 5.5 || (! $s['id'] && count(Live::spots()) > 1)) {
                continue;
            }
            $where = $s['id'] ? $s['name'] : 'Your land';
            $need = collect(self::crops($s))->map(fn ($c) => self::lime($d, $c)['now'])->max();
            if ($need > 0) {
                $out[] = ['theme' => 'place', 'level' => $d['ph'][0] < 5.0 ? 'warning' : 'info', 'title' => "{$where} is probably too acid", 'why' => 'The soil map puts it near pH '.round($d['ph'][0], 1).'. In acid soil, plants cannot use much of the fertiliser you pay for.', 'do' => 'Test the soil. If it agrees, give about '.self::weight($need).' of lime a hectare, two to three months before you plant.', 'url' => '/admin/soil?plot='.$s['id'], 'link' => 'See the soil'];
            }
        }

        return $out;
    }

    public function facts(): ?array
    {
        $out = [];
        foreach (array_slice(Live::spots(), 0, 8) as $s) {
            $d = Live::get(self::key($s));
            if ($d && ! isset($d['none'])) {
                $out[$s['name']] = ['ph' => $d['ph'][0], 'soil' => config('live.soil.textures')[$d['texture'] ?? 0] ?? null, 'low_in' => collect(config('live.soil.food'))->filter(fn ($f, $k) => isset($d[$k]) && $d[$k][0] < $f[2])->map(fn ($f) => $f[0])->values()->all()];
            }
        }

        return $out ?: null;
    }
}
