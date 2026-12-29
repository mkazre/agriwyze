<?php

/** Formats an amount in the farm's base currency. */
function money(mixed $v): string
{
    $v = (float) $v;

    return ($v < 0 ? '-' : '').'$'.number_format(abs($v), 2);
}

/** Formats a KPI from CycleMetrics. */
function kpi(array $k): string
{
    if ($k['unit'] === 'money') {
        return abs($k['value']) < 1 && $k['value'] != 0 ? '$'.number_format($k['value'], 3) : money($k['value']);
    }
    $v = is_float($k['value']) ? rtrim(rtrim(number_format($k['value'], 3), '0'), '.') : number_format((float) $k['value']);

    return trim($v.($k['unit'] === '%' ? '%' : ' '.$k['unit']));
}
