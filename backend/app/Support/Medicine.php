<?php

namespace App\Support;

/** Reads config/medicines.php and works doses out for real animals and fields. */
class Medicine
{
    private const WHO = ['broilers' => 'birds', 'layers' => 'birds', 'roadrunners' => 'birds', 'turkeys' => 'birds', 'dairy' => 'cattle', 'beef' => 'cattle'];

    /** Litres of mixed spray for one hectare: a knapsack in a field, or trees sprayed until wet. */
    private const SPRAY_HA = 500;

    private const SPRAY_ORCHARD_HA = 1000;

    public static function who(string $enterprise): string
    {
        return self::WHO[$enterprise] ?? $enterprise;
    }

    public static function find(?string $key): ?array
    {
        return $key ? config("medicines.{$key}") : null;
    }

    /** [amount, unit, per, days, wait, milk or egg wait, note] or null when it is not for this animal or crop */
    public static function dose(string $key, string $enterprise): ?array
    {
        $d = config("medicines.{$key}.doses") ?? [];
        $row = $d[self::who($enterprise)] ?? $d['*'] ?? null;

        // A hen lays every day, so what may never be in an egg is never for a laying flock.
        if ($row && $enterprise === 'layers' && $row[5] === null) {
            return null;
        }

        return $row ? array_combine(['amount', 'unit', 'per', 'days', 'wait', 'milk', 'note'], $row) : null;
    }

    /** Everything that can be given to this animal or crop. */
    public static function forEnterprise(string $enterprise): array
    {
        return array_filter(config('medicines'), fn ($m, $k) => self::dose($k, $enterprise) !== null, ARRAY_FILTER_USE_BOTH);
    }

    public static function gives(string $enterprise): bool
    {
        return in_array($enterprise, ['dairy', 'layers', 'roadrunners'], true);
    }

    /**
     * @param  array{heads?: int, kg?: float|null, hectares?: float, water?: float|null}  $size
     * @return array{rate: string, total: string|null, buy: array{0: float, 1: string}|null, wait: string, days: int, meat: int, milk: int|null, note: string|null, table: list<array{0: string, 1: string}>}|null
     */
    public static function work(string $key, string $enterprise, array $size = []): ?array
    {
        $m = self::find($key);
        $d = $m ? self::dose($key, $enterprise) : null;
        if (! $d) {
            return null;
        }
        $heads = (int) ($size['heads'] ?? 0);
        $kg = $size['kg'] ?? null;
        $ha = (float) ($size['hectares'] ?? 0);
        $def = config("enterprises.types.{$enterprise}");
        $a = $d['amount'];
        $u = $d['unit'];
        $q = fn (float $v, string $unit) => self::amount($v, $unit);
        $mix = ($def['group'] ?? '') === 'Fruits' && $enterprise !== 'strawberry' ? self::SPRAY_ORCHARD_HA : self::SPRAY_HA;
        $total = $buy = null;
        $table = [];
        switch ($d['per']) {
            case 'kg':
                $strength = $m['strength'];
                if ($strength && $u === 'mg') {
                    $each = $strength / $a; // kg of animal for 1 ml
                    $rate = $each >= 1 ? '1 ml for each '.self::n($each).' kg of body weight' : $q(1 / $each, 'ml').' for each kg of body weight';
                    foreach (self::weights($enterprise) as $w) {
                        $table[] = [self::n($w).' kg', $q($w / $each, 'ml')];
                    }
                    [$one, $unit] = $kg ? [$kg / $each, 'ml'] : [null, 'ml'];
                } else {
                    $rate = self::n($a)." {$u} for each kg of body weight";
                    foreach (self::weights($enterprise) as $w) {
                        $table[] = [self::n($w).' kg', $q($w * $a, $u)];
                    }
                    [$one, $unit] = $kg ? [$kg * $a, $u] : [null, $u];
                }
                if ($one && $heads) {
                    $total = 'About '.$q($one, $unit).' for one of about '.self::n($kg).' kg. For all '.number_format($heads).': '.$q($one * $heads, $unit).($d['days'] > 1 ? ' a day' : '').'.';
                    $buy = [$one * $heads * $d['days'] * 1.1, $unit];
                }
                break;
            case 'l':
                $grams = $m['powder'] ? $a / 1000 / ($m['powder'] / 100) : null;
                $rate = $q($a, $u).' in each litre of water'.($grams ? '. With a '.$m['powder'].'% powder that is '.self::n($grams).' g' : '');
                $litres = isset($size['water']) && $heads ? $size['water'] * $heads : null;
                if ($litres && $enterprise !== 'fish') {
                    $need = $grams ? [$grams * $litres, 'g'] : [$a * $litres, $u];
                    $total = 'Your '.number_format($heads).' drink about '.self::n(round($litres)).' litres a day: mix in '.$q(...$need).' a day.';
                    $buy = [$need[0] * $d['days'], $need[1]];
                }
                break;
            case 'head':
                $rate = self::n($a).' '.$u.' for each '.(['birds' => 'bird', 'cattle' => 'animal', 'pigs' => 'pig'][self::who($enterprise)] ?? 'animal');
                if ($m['strength'] && $u === 'mg') {
                    $rate = $q($a / $m['strength'], 'ml').' for each';
                    [$a, $u] = [$a / $m['strength'], 'ml'];
                }
                if ($heads && ! $d['note']) {
                    $total = 'For all '.number_format($heads).': '.$q($a * $heads, $u).'.';
                    $buy = [$a * $heads * (in_array($u, ['dose', 'doses'], true) ? 1.05 : 1), $u];
                }
                break;
            case '100l':
                $rate = $q($a, $u).' in 100 litres of water, or '.$q($a / 5, $u).' in a 20 litre sprayer';
                if ($m['kind'] === 'dip' && $heads) {
                    $litres = $heads * (self::who($enterprise) === 'cattle' ? 5 : 2);
                    $total = 'For all '.number_format($heads).': about '.number_format($litres).' litres of mixed dip, with '.$q($a * $litres / 100, $u).' of product.';
                    $buy = [$a * $litres / 100, $u];
                } elseif ($ha > 0) {
                    $total = 'For '.self::n($ha).' ha: about '.number_format($ha * $mix).' litres of spray, with '.$q($a * $ha * $mix / 100, $u).' of product.';
                    $buy = [$a * $ha * $mix / 100, $u];
                }
                break;
            case 'ha':
                $rate = $q($a, $u).' for each hectare'.($m['kind'] === 'spray' && ! in_array($key, ['stem-borer', 'fruit-fly'], true) ? ', or about '.$q($a * 20 / $mix, $u).' in a 20 litre sprayer' : '');
                if ($ha > 0) {
                    $total = 'For '.self::n($ha).' ha: '.$q($a * $ha, $u).'.';
                    $buy = [$a * $ha, $u];
                }
                break;
            case 'tree':
                $rate = $q($a, $u).' for each plant';
                if ($ha > 0 && ! empty($def['row_cm'])) {
                    $trees = (int) round($ha * 1e8 / ($def['row_cm'] * $def['plant_cm']));
                    $total = 'For about '.number_format($trees).' plants on '.self::n($ha).' ha: '.$q($a * $trees, $u).'.';
                    $buy = [$a * $trees, $u];
                }
                break;
            case 'm2':
                $rate = $q($a, $u).' for each square metre';
                if ($enterprise === 'fish' && $heads) {
                    $area = $heads / 3;
                    $total = 'For a pond of about '.number_format($area).' square metres: '.$q($a * $area, $u).'.';
                    $buy = [$a * $area, $u];
                }
                break;
            default:
                $rate = self::n($a).' '.$u;
        }

        $wait = [];
        $crop = ($def['engine'] ?? '') === 'crop';
        if ($d['wait'] > 0) {
            $wait[] = $d['wait'].' days before '.($crop ? 'you harvest' : ($enterprise === 'fish' ? 'you eat or sell the fish' : 'slaughter'));
        }
        if (self::gives($enterprise)) {
            $wait[] = $d['milk'] === null ? 'never for animals whose '.($enterprise === 'dairy' ? 'milk' : 'eggs').' you use' : ($d['milk'] > 0 ? $d['milk'].' days before you use '.($enterprise === 'dairy' ? 'milk' : 'eggs') : null);
        }
        $wait = array_filter($wait);

        return ['rate' => $rate, 'total' => $total, 'buy' => $buy, 'wait' => $wait ? 'Wait '.implode(', and ', $wait).'.' : 'No waiting time.', 'days' => $d['days'], 'meat' => $d['wait'], 'milk' => $d['milk'], 'note' => $d['note'], 'table' => $table];
    }

    /** One sentence for a task, an alert or the phone. */
    public static function sentence(string $key, string $enterprise, array $size = []): string
    {
        $w = self::work($key, $enterprise, $size);
        $m = self::find($key);

        return $w ? $m['name'].': '.$w['rate'].($w['days'] > 1 ? ", for {$w['days']} days" : '').'.'.($w['total'] ? ' '.$w['total'] : '').($w['note'] ? ' '.ucfirst($w['note']).'.' : '').' '.$w['wait'] : '';
    }

    private static function weights(string $enterprise): array
    {
        return match (self::who($enterprise)) { 'cattle' => [50, 100, 200, 300, 400, 500], 'goats', 'sheep' => [5, 10, 20, 30, 40, 60], 'pigs' => [10, 25, 50, 75, 100, 150], 'rabbits' => [1, 2, 3, 4], default => [] };
    }

    public static function n(float $v): string
    {
        $s = number_format($v, $v < 1 ? 2 : ($v < 100 ? 1 : 0));

        return str_contains($s, '.') ? (rtrim(rtrim($s, '0'), '.') ?: '0') : $s;
    }

    public static function amount(float $v, string $unit): string
    {
        if ($unit === 'dose' || $unit === 'doses') {
            return number_format(ceil($v)).($v > 1 ? ' doses' : ' dose');
        }
        foreach (['mg' => ['g', 1000], 'g' => ['kg', 1000], 'ml' => ['l', 1000], 'kg' => ['t', 10000]] as $small => [$big, $x]) {
            if ($unit === $small && $v >= $x) {
                return self::amount($small === 'kg' ? $v / 1000 : $v / $x, $big);
            }
        }
        $names = ['l' => $v == 1 ? 'litre' : 'litres', 't' => 'tonnes'];

        return self::n($v).' '.($names[$unit] ?? $unit);
    }
}
