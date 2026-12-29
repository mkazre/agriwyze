<?php

namespace App\Services;

/**
 * Least-cost ration formulation. A small linear programme solved with the
 * Big-M simplex method and Bland's rule, which cannot cycle.
 */
class RationSolver
{
    /**
     * @param  array<int, array{name: string, price: float, min?: float, max?: float, nutrients: array<string, float>}>  $feeds  min/max are % of the mix
     * @param  array<string, array{min?: ?float, max?: ?float}>  $needs  per kg of mix, in the nutrients' own unit
     * @return ?array{cost: float, mix: array, nutrients: array} null when no mix can meet the limits
     */
    public function solve(array $feeds, array $needs): ?array
    {
        $n = count($feeds);
        $rows = [[array_fill(0, $n, 1.0), '=', 1.0]];
        foreach ($needs as $nutrient => $limit) {
            $coef = array_map(fn ($f) => (float) ($f['nutrients'][$nutrient] ?? 0), $feeds);
            // Scale rows so that ME (thousands) and calcium (single digits) are comparable.
            $scale = max(1e-9, max(array_map('abs', $coef)));
            foreach (['min' => '>', 'max' => '<'] as $side => $sign) {
                if (($limit[$side] ?? null) !== null) {
                    $rows[] = [array_map(fn ($c) => $c / $scale, $coef), $sign, $limit[$side] / $scale];
                }
            }
        }
        foreach ($feeds as $i => $f) {
            $unit = array_fill(0, $n, 0.0);
            $unit[$i] = 1.0;
            if (($f['min'] ?? 0) > 0) {
                $rows[] = [$unit, '>', $f['min'] / 100];
            }
            if (($f['max'] ?? 100) < 100) {
                $rows[] = [$unit, '<', $f['max'] / 100];
            }
        }

        $x = $this->simplex(array_column($feeds, 'price'), $rows);
        if ($x === null) {
            return null;
        }
        $mix = [];
        $cost = 0;
        foreach ($feeds as $i => $f) {
            $cost += $x[$i] * $f['price'];
            if ($x[$i] > 1e-5) {
                $mix[] = ['name' => $f['name'], 'percent' => round($x[$i] * 100, 2), 'cost' => round($x[$i] * $f['price'], 4)];
            }
        }
        usort($mix, fn ($a, $b) => $b['percent'] <=> $a['percent']);
        $nutrients = [];
        foreach (array_keys($needs) as $k) {
            $nutrients[$k] = round(array_sum(array_map(fn ($f, $q) => ($f['nutrients'][$k] ?? 0) * $q, $feeds, $x)), 3);
        }

        return ['cost' => round($cost, 4), 'mix' => $mix, 'nutrients' => $nutrients];
    }

    /** Minimise c.x subject to rows [coefficients, sign, rhs], x >= 0. */
    private function simplex(array $c, array $rows): ?array
    {
        $n = count($c);
        $m = count($rows);
        $bigM = 1e5 * max(1, max(array_map('abs', $c)));
        $cost = array_map('floatval', $c);
        $table = [];
        $basis = [];
        foreach ($rows as $r => [$coef, , $rhs]) {
            $table[$r] = $coef;
            $b[$r] = (float) $rhs;
        }
        $add = function (int $row, float $value, float $price) use (&$table, &$cost, $m) {
            foreach (range(0, $m - 1) as $r) {
                $table[$r][] = $r === $row ? $value : 0.0;
            }
            $cost[] = $price;

            return count($cost) - 1;
        };
        $artificial = [];
        foreach ($rows as $r => [, $sign]) {
            if ($sign === '<') {
                $basis[$r] = $add($r, 1.0, 0.0);
                continue;
            }
            if ($sign === '>') {
                $add($r, -1.0, 0.0);
            }
            $artificial[] = $basis[$r] = $add($r, 1.0, $bigM);
        }

        for ($step = 0; $step < 2000; $step++) {
            $enter = null;
            foreach ($cost as $j => $cj) {
                $reduced = $cj;
                foreach ($basis as $r => $bj) {
                    $reduced -= $cost[$bj] * $table[$r][$j];
                }
                if ($reduced < -1e-7) {
                    $enter = $j;
                    break;
                }
            }
            if ($enter === null) {
                $x = array_fill(0, count($cost), 0.0);
                foreach ($basis as $r => $j) {
                    $x[$j] = $b[$r];
                }
                foreach ($artificial as $j) {
                    if ($x[$j] > 1e-6) {
                        return null;
                    }
                }

                return array_slice($x, 0, $n);
            }
            $leave = null;
            $best = INF;
            foreach ($basis as $r => $bj) {
                if ($table[$r][$enter] > 1e-9) {
                    $ratio = $b[$r] / $table[$r][$enter];
                    if ($ratio < $best - 1e-12 || (abs($ratio - $best) <= 1e-12 && $bj < $basis[$leave])) {
                        [$best, $leave] = [$ratio, $r];
                    }
                }
            }
            if ($leave === null) {
                return null;
            }
            $pivot = $table[$leave][$enter];
            $table[$leave] = array_map(fn ($v) => $v / $pivot, $table[$leave]);
            $b[$leave] /= $pivot;
            foreach (array_keys($basis) as $r) {
                if ($r !== $leave && abs($k = $table[$r][$enter]) > 1e-12) {
                    foreach ($table[$r] as $j => $v) {
                        $table[$r][$j] = $v - $k * $table[$leave][$j];
                    }
                    $b[$r] -= $k * $b[$leave];
                }
            }
            $basis[$leave] = $enter;
        }

        return null;
    }
}
