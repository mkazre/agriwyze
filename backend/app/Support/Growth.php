<?php

namespace App\Support;

use App\Models\Cycle;

/** What to expect from an animal of a given age: weight, feed, water, eggs. */
class Growth
{
    public static function at(string $enterprise, string $what, int $age): ?float
    {
        $curve = config("growth.{$enterprise}.{$what}");
        if (! $curve) {
            return null;
        }
        $day = array_key_first($curve);
        $value = $curve[$day];
        foreach ($curve as $d => $v) {
            if ($age <= $d) {
                return $d === $day ? (float) $v : $value + ($v - $value) * max(0, $age - $day) / ($d - $day);
            }
            [$day, $value] = [$d, $v];
        }

        return (float) $value;
    }

    /** Weight used for doses: weighed in the last week if we have it, or else the usual one. */
    public static function weight(Cycle $c): ?float
    {
        $r = $c->dailyRecords()->whereNotNull('avg_weight_kg')->whereDate('date', '>=', today()->subDays(7))->latest('date')->first();

        return $r?->avg_weight_kg ? (float) $r->avg_weight_kg : self::at($c->enterprise, 'weight', $c->age());
    }

    /** What today's record should look like, for one-tap filling and to spot trouble. */
    public static function today(Cycle $c, int $alive): array
    {
        if (! app(Access::class)->has('growth')) {
            return [];
        }
        $age = $c->age();
        $fields = $c->definition()['fields'] ?? [];
        $out = [];
        $put = function (string $field, ?float $v, int $round) use (&$out, $fields) {
            if ($v !== null && $v > 0 && in_array($field, $fields, true)) {
                $out[$field] = round($v, $round);
            }
        };
        $feed = self::at($c->enterprise, 'feed', $age);
        $put('feed_kg', $feed === null ? null : $feed * $alive / 1000, $alive > 100 ? 0 : 1);
        $water = self::at($c->enterprise, 'water', $age);
        $put('water_l', $water === null ? null : $water * $alive, $alive > 50 ? 0 : 1);
        $lay = self::at($c->enterprise, 'lay', $age);
        $put('eggs', $lay === null ? null : $lay * $alive / 100, 0);
        if (config("growth.{$c->enterprise}.weight") && count(config("growth.{$c->enterprise}.weight")) > 1) {
            $put('avg_weight_kg', self::at($c->enterprise, 'weight', $age), 2);
        }

        return $out;
    }
}
