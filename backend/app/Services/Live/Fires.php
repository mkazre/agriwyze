<?php

namespace App\Services\Live;

use App\Models\Farm;
use App\Models\LiveData;
use App\Services\Weather\Weather;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/** Heat seen by satellites in the last day, by distance from the farm. Whole regions are read, so no farm's place is sent out. */
class Fires
{
    public function keys(): array
    {
        $k = app(\App\Support\CurrentFarm::class)->farm->weather_key;

        return $k ? ["fires:$k"] : [];
    }

    private static function region(float $lat, float $lon): ?string
    {
        foreach (config('live.fires.regions') as $name => [$s, $n, $w, $e]) {
            if ($lat >= $s && $lat < $n && $lon >= $w && $lon < $e) {
                return $name;
            }
        }

        return null;
    }

    public function fetch(string $arg): array
    {
        $spot = fn (string $k) => array_map('floatval', explode(',', $k));
        $region = self::region(...$spot($arg));
        if (! $region) {
            return ['none' => true];
        }
        // One reading of the region serves every farm in it.
        $all = Farm::whereNotNull('weather_key')->distinct()->pluck('weather_key')->push($arg)->unique()->filter(fn ($k) => self::region(...$spot($k)) === $region);
        $near = [];
        foreach ($all as $k) {
            [$lat, $lon] = $spot($k);
            for ($a = (int) floor($lat) - 1; $a <= floor($lat) + 1; $a++) {
                for ($o = (int) floor($lon) - 1; $o <= floor($lon) + 1; $o++) {
                    $near["$a,$o"][] = $k;
                }
            }
        }
        $found = array_fill_keys($all->all(), []);
        $good = 0;
        foreach (config('live.fires.satellites') as $s) {
            $r = rescue(fn () => Http::withUserAgent('Agriwyze/1.0')->connectTimeout(10)->timeout(25)->get(sprintf(config('live.fires.url'), $s, $region)));
            if (! $r?->successful() || ! str_starts_with($r->body(), 'latitude,longitude')) {
                continue;
            }
            $good++;
            $lines = explode("\n", trim($r->body()));
            $col = array_flip(explode(',', trim(array_shift($lines))));
            foreach ($lines as $line) {
                $f = explode(',', trim($line));
                if (count($f) < count($col)) {
                    continue;
                }
                $cell = floor((float) $f[0]).','.floor((float) $f[1]);
                if (! isset($near[$cell]) || ($f[$col['confidence']] ?? '') === 'low') {
                    continue;
                }
                foreach ($near[$cell] as $k) {
                    [$lat, $lon] = $spot($k);
                    if (Live::km($lat, $lon, (float) $f[0], (float) $f[1]) <= config('live.fires.far') + 5) {
                        $found[$k][] = [(float) $f[0], (float) $f[1], $f[$col['acq_date']].' '.substr(str_pad($f[$col['acq_time']], 4, '0', STR_PAD_LEFT), 0, 2).':'.substr(str_pad($f[$col['acq_time']], 4, '0', STR_PAD_LEFT), 2), (float) $f[$col['frp']]];
                    }
                }
            }
        }
        if (! $good) {
            throw new \RuntimeException('No fire list could be read.');
        }
        foreach ($found as $k => $list) {
            // Close ones are kept when a region is burning everywhere.
            [$lat, $lon] = $spot($k);
            usort($list, fn ($x, $y) => Live::km($lat, $lon, $x[0], $x[1]) <=> Live::km($lat, $lon, $y[0], $y[1]));
            $found[$k] = ['fires' => array_slice($list, 0, 400)];
            if ($k !== $arg) {
                LiveData::updateOrCreate(['key' => "fires:$k"], ['data' => $found[$k], 'fetched_at' => now(), 'tried_at' => now()]);
            }
        }

        return $found[$arg];
    }

    /** Fires of the last day, joined when they are part of one front, nearest first. */
    private function near(): ?array
    {
        $home = Live::home();
        $key = $this->keys()[0] ?? null;
        $d = $key ? Live::get($key) : null;
        if (! $home || ! $d || isset($d['none'])) {
            return null;
        }
        [$lat, $lon] = $home;
        $groups = [];
        foreach ($d['fires'] as [$a, $o, $at, $power]) {
            $at = Carbon::parse($at, 'UTC')->setTimezone(config('app.timezone'));
            $km = Live::km($lat, $lon, $a, $o);
            if ($at->lt(now()->subHours(30)) || $km > config('live.fires.far')) {
                continue;
            }
            foreach ($groups as &$g) {
                if (Live::km($g['lat'], $g['lon'], $a, $o) < 1.5) {
                    $g['count']++;
                    $g['at'] = $at->max($g['at']);
                    $g['power'] = max($g['power'], $power);
                    if ($km < $g['km']) {
                        [$g['km'], $g['lat'], $g['lon'], $g['from']] = [$km, $a, $o, Live::bearing($lat, $lon, $a, $o)];
                    }

                    continue 2;
                }
            }
            unset($g);
            $groups[] = ['km' => $km, 'lat' => $a, 'lon' => $o, 'from' => Live::bearing($lat, $lon, $a, $o), 'at' => $at, 'count' => 1, 'power' => $power];
        }
        unset($g);
        usort($groups, fn ($x, $y) => $x['km'] <=> $y['km']);
        // Wind that blows from the fire to the farm is what matters most.
        $wind = Live::has('weather') ? app(Weather::class)->forecast()?->hours[0] ?? null : null;
        foreach ($groups as &$g) {
            $turn = $wind && $wind['from'] !== null ? abs(fmod($g['from'] - $wind['from'] + 540, 360) - 180) : null;
            $g['toward'] = $turn !== null && $turn <= 45 && $wind['wind'] >= 5;
            $g['level'] = $g['km'] <= config('live.fires.near') || ($g['toward'] && $g['km'] <= config('live.fires.watch')) ? 'critical' : ($g['km'] <= config('live.fires.watch') ? 'warning' : null);
        }

        return $groups;
    }

    private static function far(float $km): string
    {
        return $km < 1 ? 'less than 1 km' : round($km, $km < 10 ? 1 : 0).' km';
    }

    public function page(array $q): array
    {
        $home = Live::home();
        $out = ['title' => 'Fires near you', 'intro' => 'Satellites look for heat on the ground several times a day. We show what they saw within '.config('live.fires.far').' km of your farm in the last day.', 'blocks' => [], 'needs' => $home ? null : 'pin'];
        $near = $this->near();
        if ($home && ! $home[2]) {
            $out['loose'] = true;
        }
        if ($near === null) {
            return $out;
        }
        $close = array_filter($near, fn ($g) => $g['level']);
        $first = $near[0] ?? null;
        $out['blocks'][] = match (true) {
            ! $first => ['type' => 'note', 'level' => 'good', 'title' => 'No fire seen near you', 'text' => 'Nothing within '.config('live.fires.far').' km in the last day. Small fires and fires under cloud can be missed, so keep your eyes open too.'],
            ! $close => ['type' => 'note', 'level' => 'good', 'title' => 'No fire is close', 'text' => 'The nearest is '.self::far($first['km']).' to the '.Live::side($first['from']).'.'],
            default => ['type' => 'note', 'level' => $first['level'], 'title' => 'Fire '.self::far($first['km']).' to the '.Live::side($first['from']), 'text' => 'Seen '.$first['at']->diffForHumans().'.'.($first['toward'] ? ' The wind blows from there to you.' : '').' It may be a neighbour clearing land. Call them or go and look now.'],
        };
        if ($near) {
            $out['blocks'][] = ['type' => 'list', 'title' => 'What the satellites saw', 'icon' => 'heat', 'rows' => array_map(fn ($g) => ['title' => ucfirst(self::far($g['km'])).' to the '.Live::side($g['from']), 'text' => 'Last seen '.$g['at']->format('D j M, H:i').'. '.($g['count'] > 3 ? 'A wide fire.' : ($g['power'] > 20 ? 'A hot fire.' : 'A small fire.')).($g['toward'] ? ' The wind blows from there to you.' : ''), 'value' => ['critical' => 'Act now', 'warning' => 'Watch it'][$g['level']] ?? 'Far', 'level' => $g['level']], array_slice($near, 0, 12))];
        }
        $out['blocks'][] = $close
            ? ['type' => 'steps', 'title' => 'If it is a wild fire', 'items' => ['Get people to safety first. Tell your neighbours and call the fire service or your local council.', 'Move animals to bare or ploughed ground, on the side the wind comes from. Open gates so they are not trapped.', 'Wet the grass round houses, hay and fuel. Clear a strip 5 metres wide down to bare soil.', 'Never fight a fire alone, or stand where the wind blows it to you.']]
            : ['type' => 'steps', 'title' => 'Before the dry months', 'items' => ['Clear strips down to bare soil. In Zimbabwe the law asks for 9 metres on your side of the boundary and 4.5 metres inside the farm, ready before 31 July.', 'Keep hay in two places, away from fuel and from the road.', 'Keep beaters, full drums and a sprayer with water ready.', 'Agree with neighbours whom to call, day or night.']];

        return $out;
    }

    public function findings(): array
    {
        $g = $this->near()[0] ?? null;

        return $g && $g['level'] ? [['theme' => 'losses', 'level' => $g['level'], 'title' => 'Fire '.self::far($g['km']).' to the '.Live::side($g['from']).(Live::home()[2] ? '' : ' of '.app(\App\Support\CurrentFarm::class)->farm->weather_place), 'why' => 'A satellite saw it '.$g['at']->diffForHumans().'.'.($g['toward'] ? ' The wind blows from there to you.' : ''), 'do' => 'Call your neighbours or go and look now. Then see what to do if it is a wild fire.', 'url' => '/admin/fires', 'link' => 'See the fires']] : [];
    }

    public function facts(): ?array
    {
        $near = $this->near();

        return $near === null ? null : array_map(fn ($g) => self::far($g['km']).' '.Live::side($g['from']).', '.$g['at']->format('j M H:i'), array_slice($near, 0, 5));
    }
}
