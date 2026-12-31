<?php

namespace App\Models;

class FarmReport extends FarmModel
{
    protected $casts = ['data' => 'array', 'until' => 'date', 'stopped_at' => 'datetime'];

    /** Shows whether anything was changed after it was made. */
    public static function markOf(array $data): string
    {
        $sort = function (&$a) use (&$sort) {
            if (is_array($a)) {
                ksort($a);
                array_walk($a, $sort);
            } elseif (is_int($a) || is_float($a)) {
                $a = number_format((float) $a, 4, '.', '');
            }
        };
        $sort($data);

        return hash_hmac('sha256', json_encode($data), config('app.key'));
    }
}
