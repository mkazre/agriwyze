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
        $z = $farm?->zone ? config("places.zones.{$farm->zone}") : null;

        return $z ? $z + ['key' => $farm->zone] : null;
    }

    /** good, hard, or null when the enterprise is neither special nor risky here. */
    public static function suits(?Farm $farm, string $enterprise): ?string
    {
        $z = self::of($farm);

        return match (true) { ! $z => null, in_array($enterprise, $z['best'], true) => 'good', in_array($enterprise, $z['hard'], true) => 'hard', default => null };
    }
}
