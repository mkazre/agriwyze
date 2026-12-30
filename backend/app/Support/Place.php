<?php

namespace App\Support;

use App\Models\Farm;

/** What the farm's place means for what it grows. */
class Place
{
    public static function zone(?string $region): ?string
    {
        $r = strtolower((string) $region);
        $best = [0, null];
        foreach (config('places.districts') as $zone => $names) {
            foreach ($names as $n) {
                if (preg_match('/(?<![a-z])'.preg_quote($n, '/').'(?![a-z])/', $r)) {
                    // A district says more than its province.
                    $weight = strlen($n) - (preg_match('/land|midlands/', $n) ? 100 : 0) + 200;
                    $best = $weight > $best[0] ? [$weight, $zone] : $best;
                }
            }
        }

        return $best[1];
    }

    public static function of(?Farm $farm): ?array
    {
        $z = $farm?->zone && app(Access::class)->has('place') ? config("places.zones.{$farm->zone}") : null;

        return $z ? $z + ['key' => $farm->zone] : null;
    }

    /**
     * The point on the map a farm's weather is taken from: its own coordinates, or the place it typed,
     * found in our own list. Rounded to about 5 km, so it never points at a home.
     *
     * @return ?array{key: string, name: string}
     */
    public static function point(?string $text, ?string $country = 'ZW', mixed $lat = null, mixed $lon = null): ?array
    {
        $key = fn (float $a, float $o) => sprintf('%.2f,%.2f', round($a * 20) / 20 + 0, round($o * 20) / 20 + 0);
        if (is_numeric($lat) && is_numeric($lon) && ($lat != 0 || $lon != 0)) {
            return ['key' => $key((float) $lat, (float) $lon), 'name' => 'your farm'.(($n = self::nearest((float) $lat, (float) $lon)) ? ", near $n" : '')];
        }
        $p = self::find((string) $text, $country ?: 'ZW');

        return $p ? ['key' => $key($p[0], $p[1]), 'name' => $p[2]] : null;
    }

    /** The town or village closest to a point, up to 60 km away. */
    public static function nearest(float $lat, float $lon): ?string
    {
        $best = [60.0, null];
        foreach (file(resource_path('data/places.tsv'), FILE_IGNORE_NEW_LINES) as $line) {
            $r = explode("\t", $line);
            if ($r[0] === '#' || (int) $r[4] < 0 || abs($r[2] - $lat) > .6) {
                continue;
            }
            $km = 111.2 * hypot($r[2] - $lat, ($r[3] - $lon) * cos(deg2rad($lat)));
            $best = $km < $best[0] ? [$km, ucwords($r[1])] : $best;
        }

        return $best[1];
    }

    /** @return ?array{0: float, 1: float, 2: string} */
    public static function find(string $text, string $country): ?array
    {
        $clean = fn (string $s) => trim(preg_replace('/\s+/', ' ', preg_replace('/[^a-z ]+/', ' ', strtolower(\Illuminate\Support\Str::ascii($s)))));
        $parts = array_values(array_filter(array_map($clean, preg_split('/[,;\/()]|\bnear\b/i', $text)), fn ($s) => strlen($s) > 2));
        if (! $parts) {
            return null;
        }
        $all = [];
        $countries = [];
        foreach (file(resource_path('data/places.tsv'), FILE_IGNORE_NEW_LINES) as $line) {
            $r = explode("\t", $line);
            if ($r[0] === '#') {
                $countries[$r[2]] = $r[1];
            } else {
                $all[$r[0]][$clean($r[1])] = [(float) $r[2], (float) $r[3], ucwords($r[1]), (int) $r[4]];
            }
        }
        // "Lusaka, Zambia" is somewhere else, whatever country the farm was opened in.
        foreach ($parts as $i => $s) {
            if (isset($countries[$s]) && count($parts) > 1) {
                $country = $countries[$s];
                unset($parts[$i]);
            }
        }
        $found = self::among($all[$country] ?? [], $parts);
        // A place we do not know here may lie across the border. The country is shown, so a wrong guess is seen.
        $near = array_diff(array_unique(['ZA', 'ZW', 'BW', 'ZM', 'MZ', 'MW', 'NA', ...array_keys($all)]), [$country]);
        foreach ($found ? [] : $near as $c) {
            if ($hit = array_values(array_filter(array_map(fn ($s) => $all[$c][$s] ?? null, $parts)))[0] ?? null) {
                $found = [$hit[0], $hit[1], $hit[2].', '.ucwords(array_search($c, $countries))];
                break;
            }
        }

        return $found;
    }

    private static function among(array $mine, array $parts): ?array
    {
        foreach ($parts as $s) {
            $s = preg_replace('/ (district|rural|urban|town|city|farms?)$/', '', $s);
            if (isset($mine[$s]) && $mine[$s][3] >= 0) {
                return $mine[$s];
            }
        }
        // Then the best-known name inside a longer text. Hamlets are left out: they share names with too much else.
        $best = null;
        foreach ($mine as $name => $p) {
            if ($p[3] >= 5000 && preg_match('/(?<![a-z])'.$name.'(?![a-z])/', implode(' ', $parts)) && (! $best || $p[3] > $best[3])) {
                $best = $p;
            }
        }
        foreach ($best ? [] : $parts as $s) {
            $best ??= $mine[$s] ?? null; // a whole province is better than nothing
        }

        return $best;
    }

    /** good, hard, or null when the enterprise is neither special nor risky here. */
    public static function suits(?Farm $farm, string $enterprise): ?string
    {
        $z = self::of($farm);

        return match (true) { ! $z => null, in_array($enterprise, $z['best'], true) => 'good', in_array($enterprise, $z['hard'], true) => 'hard', default => null };
    }
}
