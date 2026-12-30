<?php

namespace App\Services\Live;

use App\Models\Cycle;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/**
 * How green each field is, seen from space every few days. Healthy leaves send back near-infrared light and
 * swallow red light; the green score is made from the two. We read a square the size of the field round its pin.
 */
class Field
{
    public static function key(array $spot): string
    {
        return sprintf('field:%.5f,%.5f,%s', $spot['lat'], $spot['lon'], round(min(config('live.field.max_ha'), $spot['ha'] ?? 1), 2));
    }

    /** Only fields: the farm's own pin is mostly a house or a gate. */
    public static function spots(): array
    {
        return array_values(array_filter(Live::spots(), fn ($s) => $s['id']));
    }

    public function keys(): array
    {
        return array_map(self::key(...), array_filter(self::spots(), fn ($s) => ($s['ha'] ?? 1) >= config('live.field.min_ha')));
    }

    public function fetch(string $arg, ?array $old): array
    {
        [$lat, $lon, $ha] = array_map('floatval', explode(',', $arg));
        $c = config('live.field');
        $n = max(3, min(200, (int) round(sqrt($ha * 10000) / 10))); // squares of 10 metres along one side
        $since = now()->subDays($c['days']);
        $d = $old ?? ['shots' => [], 'seen' => [], 'grid' => null];
        $d['shots'] = array_values(array_filter($d['shots'], fn ($s) => $s['date'] >= $since->toDateString()));
        $d['seen'] = array_values(array_filter($d['seen'], fn ($s) => $s >= $since->toDateString()));
        // Once we have enough, only newer pictures matter.
        $from = count($d['shots']) >= $c['keep'] ? Carbon::parse($d['shots'][0]['date'])->addDay() : $since;
        // The search is told an area of about 7 km, never the field.
        [$a, $o] = [round($lat * 20) / 20, round($lon * 20) / 20];
        $r = Http::withUserAgent('Agriwyze/1.0')->connectTimeout(10)->timeout(30)->post($c['search'], ['collections' => ['sentinel-2-l2a'], 'bbox' => [$o - .03, $a - .03, $o + .03, $a + .03], 'datetime' => $from->utc()->format('Y-m-d\T00:00:00\Z').'/..', 'limit' => 100,
            'query' => ['eo:cloud_cover' => ['lt' => 85]], 'sortby' => [['field' => 'properties.datetime', 'direction' => 'desc']]])->throw();
        $days = collect($r->json('features') ?? [])->groupBy(fn ($f) => substr($f['properties']['datetime'], 0, 10))->except(array_merge($d['seen'], array_column($d['shots'], 'date')));
        [$start, $new, $left] = [microtime(true), 0, $days->count()];
        foreach ($days as $date => $list) {
            // A few at a time, so one job stays short. The next job goes on where this one stopped.
            if ($new >= 2 || microtime(true) - $start > 40 || count($d['shots']) >= $c['keep'] && $date < $d['shots'][0]['date']) {
                break;
            }
            $left--;
            $shot = $this->read($list->all(), $lat, $lon, $n);
            if (! $shot) {
                $d['seen'][] = $date;

                continue;
            }
            $new++;
            if (! $d['grid'] || $date > $d['grid']['date']) {
                $d['grid'] = ['date' => $date, 'cells' => $shot['cells'], 'side' => $n * 10];
            }
            unset($shot['cells']);
            $d['shots'][] = ['date' => $date] + $shot;
            usort($d['shots'], fn ($x, $y) => $y['date'] <=> $x['date']);
            $d['shots'] = array_slice($d['shots'], 0, $c['keep']);
        }

        return $d + ['more' => $left > 0 && count($d['shots']) < $c['keep']];
    }

    /** One day's picture of the square, or null when clouds hide too much of it. */
    private function read(array $list, float $lat, float $lon, int $n): ?array
    {
        foreach ($list as $f) {
            $img = $f['assets'];
            if (! isset($img['red']['href'], $img['nir']['href'], $img['scl']['href'], $f['properties']['proj:epsg'])) {
                continue;
            }
            [$e, $no] = Cog::utm($lat, $lon, (int) $f['properties']['proj:epsg']);
            // Clouds first: that file is small.
            $mask = Cog::open(['scl' => $img['scl']['href']]);
            $half = $n * 5;
            [$x, $y] = Cog::at($mask['scl'], $e - $half, $no + $half);
            $m = intdiv($n, 2) + 2;
            if (! Cog::holds($mask['scl'], $x, $y, $m, $m)) {
                continue; // the field lies in the neighbouring picture
            }
            $scl = Cog::window($mask, $x, $y, $m, $m)['scl'][0];
            $open = fn (int $v) => $v >= 4 && $v <= 7; // plants, bare soil, water, or not sure. The rest is cloud, shadow or missing.
            $all = array_merge(...$scl);
            if (count(array_filter($all, $open)) < config('live.field.clear') * count($all)) {
                return null;
            }
            $files = Cog::open(['red' => $img['red']['href'], 'nir' => $img['nir']['href']]);
            [$cx, $cy] = Cog::at($files['red'], $e - $half, $no + $half);
            if (! Cog::holds($files['red'], $cx, $cy, $n, $n)) {
                continue;
            }
            $px = Cog::window($files, $cx, $cy, $n, $n);
            // Pictures made since 2022 carry 1000 extra, unless it was already taken off.
            $extra = ($f['properties']['earthsearch:boa_offset_applied'] ?? false) || (float) ($f['properties']['s2:processing_baseline'] ?? 0) < 4 ? 0 : 1000;
            $g = min($n, 12);
            $sum = $num = array_fill(0, $g * $g, 0);
            $size = $sum;
            $list2 = [];
            for ($r = 0; $r < $n; $r++) {
                for ($q = 0; $q < $n; $q++) {
                    $cell = intdiv($r * $g, $n) * $g + intdiv($q * $g, $n);
                    $size[$cell]++;
                    [$red, $nir] = [$px['red'][0][$r][$q], $px['nir'][0][$r][$q]];
                    // The cloud map has squares of 20 metres.
                    if ($red < 1 || $nir < 1 || ! $open($scl[intdiv($cy + $r, 2) - $y][intdiv($cx + $q, 2) - $x] ?? 0)) {
                        continue;
                    }
                    [$red, $nir] = [max(1, $red - $extra), max(1, $nir - $extra)];
                    $v = ($nir - $red) / ($nir + $red);
                    $sum[$cell] += $v;
                    $num[$cell]++;
                    $list2[] = $v;
                }
            }
            if (count($list2) < config('live.field.clear') * $n * $n) {
                return null;
            }

            return ['mean' => round(array_sum($list2) / count($list2), 3), 'cells' => array_map(fn ($s, $k, $z) => $k * 2 >= $z ? round($s / $k, 2) : null, $sum, $num, $size)];
        }

        return null;
    }

    /** What the pictures say about one field. */
    public static function look(array $spot, ?array $d): ?array
    {
        if (! ($d['grid'] ?? null) || ! ($d['shots'] ?? [])) {
            return null;
        }
        $now = $d['shots'][0];
        $was = collect($d['shots'])->first(fn ($s) => Carbon::parse($s['date'])->diffInDays($now['date']) >= 5);
        $cells = $d['grid']['cells'];
        $g = (int) sqrt(count($cells));
        $known = array_filter($cells, fn ($v) => $v !== null);
        $mean = $now['mean'];
        // Weak: clearly under the field's own average. In bare soil this means nothing.
        $weak = $mean < 0.25 ? [] : array_filter($known, fn ($v) => $v < $mean - max(0.1, $mean * 0.18));
        // One odd square is a tree, a path or chance. A weak part is squares that touch.
        $weak = array_filter($weak, fn ($i) => ($i % $g && isset($weak[$i - 1])) || (($i + 1) % $g && isset($weak[$i + 1])) || isset($weak[$i - $g]) || isset($weak[$i + $g]), ARRAY_FILTER_USE_KEY);
        [$row, $col] = [0, 0];
        foreach (array_keys($weak) as $i) {
            $row += intdiv($i, $g) + .5;
            $col += $i % $g + .5;
        }
        $where = null;
        if ($weak) {
            [$row, $col] = [$row / count($weak) / $g, $col / count($weak) / $g];
            $ns = $row < .4 ? 'north' : ($row > .6 ? 'south' : '');
            $ew = $col < .4 ? 'west' : ($col > .6 ? 'east' : '');
            $where = $ns || $ew ? 'on the '.implode('-', array_filter([$ns, $ew])).' side' : 'in the middle or in patches';
        }
        $c = Cycle::where('status', 'active')->where('plot_id', $spot['id'])->latest('started_on')->first();
        $long = $c ? max(1, config("enterprises.types.{$c->enterprise}.days", 120)) : null;
        $tree = $c && config("enterprises.types.{$c->enterprise}.group") === 'Fruits';
        $then = $c ? $c->started_on->diffInDays($now['date'], false) : null;

        return ['date' => Carbon::parse($now['date']), 'mean' => $mean, 'was' => $was, 'change' => $was ? round($mean - $was['mean'], 2) : null, 'weak' => array_keys($weak), 'share' => $known ? (int) round(count($weak) / count($known) * 100) : 0, 'where' => $where,
            'cycle' => $c, 'age' => $then === null ? null : (int) $then, 'ripe' => $c && ! $tree && $then > $long * 0.75, 'g' => $g, 'cells' => $cells, 'side' => $d['grid']['side']];
    }

    public static function word(float $v): string
    {
        return match (true) { $v < 0.2 => 'Bare or dry', $v < 0.35 => 'Thin green', $v < 0.5 => 'Half covered', $v < 0.65 => 'Green', default => 'Thick and green' };
    }

    /** The one thing that matters most in this field. */
    private static function verdict(array $s, array $l): array
    {
        $name = $s['name'];
        $from = $l['was'] ? Carbon::parse($l['was']['date'])->format('j M') : null;
        $check = 'Walk there today. Look under the leaves for insects, pull up a plant to see the roots, and feel if the soil is wet a hand deep.';

        return match (true) {
            $l['change'] !== null && $l['change'] <= -0.1 && $l['ripe'] => ['info', "{$name} is ripening", "It lost green since {$from}. Near harvest that is normal.", 'Check if the crop is ready, and plan the harvest.'],
            $l['change'] !== null && $l['change'] <= -0.2 => ['critical', "{$name} lost much of its green", 'The green score fell from '.self::score($l['was']['mean'])." to ".self::score($l['mean'])." since {$from}.", 'If you did not cut, weed or graze it, go and look today. '.$check],
            $l['change'] !== null && $l['change'] <= -0.1 => ['warning', "{$name} is losing green", 'The green score fell from '.self::score($l['was']['mean'])." to ".self::score($l['mean'])." since {$from}. Thin cloud can do this too.", $check],
            $l['share'] >= 8 => ['warning', "One part of {$name} is weaker", "About {$l['share']}% of the square is less green than the rest, mostly {$l['where']}.", $check],
            $l['mean'] < 0.2 && $l['age'] !== null && $l['age'] > 35 && ! $l['ripe'] => ['warning', "The crop in {$name} hardly shows", 'It is '.$l['age'].' days old, but from above the ground still looks bare.', 'Count plants in 10 metres of row. If many are missing, fill the gaps or plant again while there is time.'],
            $l['mean'] < 0.2 => ['info', "{$name} is mostly bare now", 'There is little green in the picture.', 'Nothing to do if it is not planted yet. Cover bare soil with crop remains, so that it keeps its water.'],
            default => ['good', "{$name} looks even", ($l['share'] ? 'Only small patches are weaker.' : 'No part stands out as weaker.').($l['change'] >= 0.05 ? " It is greener than on {$from}." : ''), 'Keep to your programme. We look again when the next clear picture comes.'],
        };
    }

    public static function score(float $v): int
    {
        return (int) round(max(0, $v) * 100);
    }

    public function page(array $q): array
    {
        $spots = self::spots();
        $spot = collect($spots)->firstWhere('id', (int) ($q['plot'] ?? -1)) ?? $spots[0] ?? null;
        $out = ['title' => 'Fields from above', 'intro' => 'A satellite looks at your fields every few days. See which part is weaker before you would notice it on foot.', 'spots' => $spots, 'spot' => $spot, 'blocks' => []];
        if ($spot && ($spot['ha'] ?? 1) < config('live.field.min_ha')) {
            $out['blocks'][] = ['type' => 'note', 'level' => 'warning', 'title' => 'This field is too small to see from space', 'text' => 'Each dot in the picture is 10 by 10 metres, so a field needs at least a tenth of a hectare. For small beds, photograph the plants with the Doctor.'];

            return $out;
        }
        $d = $spot ? Live::get(self::key($spot)) : null;
        $l = $spot ? self::look($spot, $d) : null;
        if (! $l) {
            if ($d) {
                $out['blocks'][] = ['type' => 'note', 'level' => 'warning', 'title' => 'No clear picture yet', 'text' => 'Clouds have hidden this field. We try again with each new picture, every two to five days.'];
            }

            return $out;
        }
        [$level, $title, $why, $do] = self::verdict($spot, $l);
        $old = (int) $l['date']->diffInDays(today());
        $out['blocks'] = [
            ['type' => 'note', 'level' => $level === 'info' ? null : $level, 'title' => $title, 'text' => "{$why} {$do}"],
            ['type' => 'stats', 'items' => array_values(array_filter([
                ['label' => 'Green score', 'value' => self::score($l['mean']).' of 100', 'hint' => self::word($l['mean']), 'level' => null],
                $l['change'] !== null ? ['label' => 'Since '.Carbon::parse($l['was']['date'])->format('j M'), 'value' => ($l['change'] > 0 ? '+' : '').round($l['change'] * 100), 'hint' => abs($l['change']) < .05 ? 'About the same' : ($l['change'] > 0 ? 'Greener' : 'Less green'), 'level' => null] : null,
                ['label' => 'Weaker part', 'value' => $l['share'].'%', 'hint' => $l['share'] ? 'Mostly '.$l['where'] : 'The field is even', 'level' => null],
                ['label' => 'Picture taken', 'value' => $l['date']->format('j M'), 'hint' => $old.' days ago'.($old > 14 ? '. Clouds hid it since' : ''), 'level' => $old > 20 ? 'warning' : null],
            ]))],
            ['type' => 'grid', 'title' => 'Your field from above', 'size' => $l['g'], 'cells' => $l['cells'], 'weak' => $l['weak'], 'alt' => "{$title}. {$why}",
                'text' => 'North is at the top. The square is '.$l['side'].' by '.$l['side'].' metres with your pin in the middle, so its corners can show a neighbour, a road or trees.'],
            ['type' => 'bars', 'title' => 'Green score over time', 'items' => array_map(fn ($s) => ['label' => Carbon::parse($s['date'])->format('j M'), 'value' => self::score($s['mean'])], array_reverse($d['shots'])), 'max' => 100, 'text' => 'Clear pictures only. A crop climbs, stays high at flowering, and falls when it ripens.'],
        ];
        if (count($d['shots']) < config('live.field.keep')) {
            $out['blocks'][] = ['type' => 'note', 'level' => null, 'title' => 'More pictures may follow', 'text' => 'We are still reading older ones. Cloudy days are left out.'];
        }

        return $out;
    }

    public function findings(): array
    {
        $out = [];
        foreach (self::spots() as $s) {
            $l = self::look($s, Live::get(self::key($s)));
            // An old picture says nothing about today.
            if (! $l || $l['date']->lt(today()->subDays(21))) {
                continue;
            }
            [$level, $title, $why, $do] = self::verdict($s, $l);
            if ($level !== 'info') {
                $out[] = ['theme' => 'growth', 'level' => $level, 'title' => $title, 'why' => $why.' Seen from space on '.$l['date']->format('j M').'.', 'do' => $do, 'url' => '/admin/satellite?plot='.$s['id'], 'link' => 'See the field'];
            }
        }

        return $out;
    }

    public function facts(): ?array
    {
        $out = [];
        foreach (array_slice(self::spots(), 0, 12) as $s) {
            if ($l = self::look($s, Live::get(self::key($s)))) {
                $out[$s['name']] = ['picture' => $l['date']->toDateString(), 'green_score_of_100' => self::score($l['mean']), 'change' => $l['change'] === null ? null : round($l['change'] * 100), 'weaker_percent' => $l['share'], 'weaker_part' => $l['where'], 'crop' => $l['cycle']?->name];
            }
        }

        return $out ?: null;
    }
}
