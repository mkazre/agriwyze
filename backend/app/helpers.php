<?php

use Illuminate\Support\HtmlString;

/** Formats an amount in the farm's base currency. */
function money(mixed $v): string
{
    $v = (float) $v;

    return ($v < 0 ? '-' : '').'$'.number_format(abs($v), 2);
}

/** An amount without empty decimals: 12, 12.5, 1 200. */
function qty(mixed $v): string
{
    return rtrim(rtrim(number_format((float) $v, 2, '.', ' '), '0'), '.');
}

/** "3 birds", "1 crate", "20 kg" */
function units(mixed $n, string $unit): string
{
    return qty($n).' '.((float) $n === 1.0 || in_array($unit, ['kg', 'fish', 'head', 'sheep'], true) ? $unit : ($unit === 'box' ? 'boxes' : \Illuminate\Support\Str::plural($unit)));
}

/** A line icon as inline SVG. Unknown names, such as values saved before the icon set, show the sprout. */
function icon(?string $name, int $size = 20): HtmlString
{
    $path = config('icons.'.$name) ?? config('icons.sprout');

    return new HtmlString('<svg class="i" width="'.$size.'" height="'.$size.'" viewBox="0 0 24 24" aria-hidden="true"><path d="'.$path.'"/></svg>');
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

/** A small help icon that explains an instruction in plain English and offers a chat with Agriwyze AI. */
function help(string $text, ?int $cycle = null): HtmlString
{
    return new HtmlString('<button type="button" class="help" data-help="'.e($text).'"'.($cycle ? ' data-cycle="'.$cycle.'"' : '').' aria-label="Explain this: '.e(\Illuminate\Support\Str::limit($text, 60)).'">?</button>');
}

/** The address of a file in "public" that changes whenever the file does, so that nobody keeps an old copy. */
function asset_v(string $file): string
{
    static $seen = [];

    return $seen[$file] ??= '/'.$file.'?v='.(@filemtime(public_path($file)) ?: 1);
}
