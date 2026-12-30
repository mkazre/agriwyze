<?php

namespace App\Services\Weather;

/** Published farm-weather formulas. Plain numbers in, plain numbers out. Temperatures in °C, water in mm. */
class Agro
{
    /** Vapour pressure of full air, in kPa. */
    public static function vapour(float $t): float
    {
        return 0.6108 * exp(17.27 * $t / ($t + 237.3));
    }

    /** Sunshine above the clouds, MJ for each square metre a day. */
    public static function sun(float $lat, int $day): float
    {
        $p = deg2rad($lat);
        $dr = 1 + 0.033 * cos(2 * M_PI / 365 * $day);
        $d = 0.409 * sin(2 * M_PI / 365 * $day - 1.39);
        $w = acos(max(-1, min(1, -tan($p) * tan($d))));

        return max(0.1, 24 * 60 / M_PI * 0.0820 * $dr * ($w * sin($p) * sin($d) + cos($p) * cos($d) * sin($w)));
    }

    /**
     * Water a short green crop uses in a day (FAO Penman-Monteith).
     * $ea: vapour in the air, kPa. $u2: wind at 2 m, m/s. $rs: sunshine on the ground, MJ/m².
     */
    public static function et0(float $max, float $min, float $ea, float $u2, float $rs, float $alt, float $lat, int $day): float
    {
        $t = ($max + $min) / 2;
        $es = (self::vapour($max) + self::vapour($min)) / 2;
        $ea = min($ea, $es);
        $slope = 4098 * self::vapour($t) / ($t + 237.3) ** 2;
        $g = 0.000665 * 101.3 * ((293 - 0.0065 * $alt) / 293) ** 5.26;
        $clear = (0.75 + 2e-5 * $alt) * self::sun($lat, $day);
        $long = 4.903e-9 * (($max + 273.16) ** 4 + ($min + 273.16) ** 4) / 2 * (0.34 - 0.14 * sqrt(max(0, $ea))) * (1.35 * min(1, max(0.3, $rs / $clear)) - 0.35);
        $net = 0.77 * $rs - $long;

        return max(0, (0.408 * $slope * $net + $g * 900 / ($t + 273) * $u2 * ($es - $ea)) / ($slope + $g * (1 + 0.34 * $u2)));
    }

    /** Warmth and damp in one number for cattle, pigs, sheep and goats. */
    public static function thi(float $t, float $rh): float
    {
        return 1.8 * $t + 32 - (0.55 - 0.0055 * $rh) * (1.8 * $t - 26);
    }

    /** Dry air temperature less wet: how fast spray drops dry. */
    public static function delta(float $t, float $rh): float
    {
        $rh = max(5, min(99, $rh));

        return $t - ($t * atan(0.151977 * sqrt($rh + 8.313659)) + atan($t + $rh) - atan($rh - 1.676331) + 0.00391838 * $rh ** 1.5 * atan(0.023101 * $rh) - 4.686035);
    }

    /** Crop water factor at one day of its life. */
    public static function factor(array $crop, int $day, ?int $days): float
    {
        [$ini, $mid, $end] = $crop;
        if (! $days) {
            return $mid;
        }
        $x = $day / $days;

        return match (true) {
            $x < 0.16 => $ini, $x < 0.44 => $ini + ($mid - $ini) * ($x - 0.16) / 0.28, $x < 0.77 => $mid, $x < 1 => $mid + ($end - $mid) * ($x - 0.77) / 0.23, default => $end,
        };
    }

    /**
     * Follows the water in the soil day by day.
     *
     * @return array{share: float, water: float} share of the best yield on rain alone, and mm of water to add for a full yield
     */
    public static function season(array $crop, int $days, array $rain, array $et0): array
    {
        [, , , $depth, $easy, $ky] = $crop;
        $soil = config('weather.soil');
        $root = 0.3;
        $dry = 0.5 * $soil * $root;
        $used = $wanted = 0.0;
        for ($d = 0; $d < $days; $d++) {
            $next = min($depth, 0.3 + max(0, $depth - 0.3) * min(1, $d / ($days * 0.5)));
            $dry += 0.5 * $soil * ($next - $root);
            $root = $next;
            $r = $rain[$d] ?? 0;
            $dry = max(0, $dry - ($r > 40 ? 40 + ($r - 40) / 2 : $r)); // half of a downpour runs off
            $all = $soil * $root;
            $want = self::factor($crop, $d, $days) * ($et0[$d] ?? 0);
            $ks = $dry <= $easy * $all ? 1 : max(0, ($all - $dry) / ($all * (1 - $easy)));
            $dry = min($all, $dry + $want * $ks);
            $used += $want * $ks;
            $wanted += $want;
        }

        return ['share' => $wanted > 0 ? max(0, min(1, 1 - ($ky ?? 1) * (1 - $used / $wanted))) : 0, 'water' => $wanted - $used];
    }
}
