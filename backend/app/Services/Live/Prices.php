<?php

namespace App\Services\Live;

use App\Models\Cycle;
use App\Support\CurrentFarm;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/** Food prices in shops and markets, town by town, and the months in which each food usually sells dearest. */
class Prices
{
    public function keys(): array
    {
        $c = app(CurrentFarm::class)->farm->country ?: 'ZW';

        return config("live.prices.countries.$c") ? ["prices:$c"] : [];
    }

    public function fetch(string $arg, ?array $old): array
    {
        $web = fn () => Http::withUserAgent('Agriwyze/1.0')->connectTimeout(10);
        $set = $web()->timeout(20)->get(config('live.prices.url').config("live.prices.countries.$arg"))->throw()->json('result');
        $file = collect($set['resources'])->first(fn ($r) => str_contains($r['url'], 'wfp_food_prices_'));
        $made = $file['last_modified'] ?? $set['metadata_modified'] ?? null;
        if ($old && $made && ($old['made'] ?? null) === $made) {
            return $old;
        }
        $tmp = tempnam(sys_get_temp_dir(), 'agw');
        try {
            $web()->timeout(60)->sink($tmp)->get($file['url'])->throw();
            $out = self::read($tmp, in_array($arg, config('live.prices.dollars_only'), true));
        } finally {
            @unlink($tmp);
        }
        if (! $out) {
            throw new \RuntimeException('The price list could not be read.');
        }

        return $out + ['made' => $made];
    }

    public static function read(string $path, bool $dollarsOnly = false): ?array
    {
        $mid = function (array $v) {
            sort($v);

            return $v[intdiv(count($v), 2)];
        };
        $in = fopen($path, 'r');
        $head = array_flip(fgetcsv($in, escape: '') ?: []);
        if (! isset($head['date'], $head['market'], $head['commodity'], $head['price'], $head['usdprice'], $head['latitude'])) {
            fclose($in);

            return null;
        }
        // The dollar column loses end zeros (10 becomes 1), so we use the usual exchange of that day and the real price.
        $worth = [];
        while (($r = fgetcsv($in, escape: '')) !== false) {
            if (isset($r[$head['usdprice']]) && (float) $r[$head['usdprice']] > 0) {
                $worth[$r[$head['date']].$r[$head['currency']]][] = (float) $r[$head['price']] / (float) $r[$head['usdprice']];
            }
        }
        $worth = array_map($mid, $worth);
        rewind($in);
        fgetcsv($in, escape: '');
        $since = today()->subMonths(config('live.prices.months'))->toDateString();
        $foods = [];
        $months = [];
        while (($r = fgetcsv($in, escape: '')) !== false) {
            if (! isset($r[$head['usdprice']]) || $r[0] === '#date' || $r[$head['category']] === 'non-food' || (float) $r[$head['price']] <= 0) {
                continue;
            }
            [$date, $food, $unit, $kind, $coin] = [$r[$head['date']], $r[$head['commodity']], $r[$head['unit']], $r[$head['pricetype']], $r[$head['currency']]];
            $usd = $coin === 'USD' ? (float) $r[$head['price']] : (float) $r[$head['price']] / max(1e-9, $worth[$date.$coin] ?? INF);
            $k = "$food|$unit|$kind";
            if ($usd <= 0) {
                continue;
            }
            if ($coin === 'USD' || ! $dollarsOnly) {
                $months[$k][substr($date, 0, 7)][] = $usd;
            }
            if ($date >= $since && $r[$head['latitude']] !== '') {
                $m = $r[$head['market']];
                if ($date > ($foods[$k][$m][3] ?? '')) {
                    $foods[$k][$m] = [$m, round((float) $r[$head['latitude']], 3), round((float) $r[$head['longitude']], 3), $date, (float) $r[$head['price']], $r[$head['currency']], round($usd, 3)];
                }
            }
        }
        fclose($in);
        $out = [];
        foreach ($foods + array_fill_keys(array_keys($months), []) as $k => $rows) {
            [$food, $unit, $kind] = explode('|', $k);
            // Each month against its own year, so that rising prices over the years do not count.
            $years = [];
            foreach ($months[$k] ?? [] as $ym => $v) {
                $years[substr($ym, 0, 4)][(int) substr($ym, 5)] = $mid($v);
            }
            $years = array_filter($years, fn ($y) => count($y) >= 9);
            $season = null;
            if (count($years) >= 3) {
                for ($m = 1; $m <= 12; $m++) {
                    $all = array_values(array_filter(array_map(fn ($y) => isset($y[$m]) ? $y[$m] / (array_sum($y) / count($y)) : null, $years)));
                    $season[$m] = count($all) >= 3 ? (int) round($mid($all) * 100) : null;
                }
            }
            if (! $rows && ! array_filter($season ?? [])) {
                continue; // neither a recent price nor a pattern over the years
            }
            $out[$k] = ['food' => $food, 'unit' => $unit, 'kind' => $kind, 'years' => count($years), 'season' => $season, 'rows' => array_values($rows)];
        }
        ksort($out);

        return $out ? ['until' => collect($out)->flatMap(fn ($f) => array_column($f['rows'], 3))->max(), 'foods' => $out] : null;
    }

    private static function mine(): array
    {
        return array_unique(array_merge(Cycle::where('status', 'active')->pluck('enterprise')->all(), app(CurrentFarm::class)->farm->enterprises ?? []));
    }

    private static function grownFrom(string $food): array
    {
        foreach (config('live.prices.from') as $like => $who) {
            if (preg_match($like, $food)) {
                return $who;
            }
        }

        return [];
    }

    private static function unit(string $u): string
    {
        return trim(preg_replace(['/\bKG\b/', '/\bG\b/', '/\bML\b/', '/^(kg|L)$/'], ['kg', 'g', 'ml', '1 $1'], $u));
    }

    private static function name(array $f): string
    {
        return $f['food'].', '.self::unit($f['unit']).($f['kind'] === 'Retail' ? '' : ' ('.strtolower($f['kind']).')');
    }

    /** What we hold, with the foods this farm produces first. */
    private function foods(): ?array
    {
        $key = $this->keys()[0] ?? null;
        $d = $key ? Live::get($key) : null;
        if (! $d) {
            return null;
        }
        $mine = self::mine();
        $since = today()->subMonths(config('live.prices.months'))->toDateString();
        $foods = [];
        foreach ($d['foods'] as $k => $f) {
            $f['rows'] = array_values(array_filter($f['rows'], fn ($r) => $r[3] >= $since));
            if ($f['rows'] || self::months($f)) {
                $foods[$k] = $f + ['own' => (bool) array_intersect(self::grownFrom($f['food']), $mine), 'sold' => (bool) self::grownFrom($f['food'])];
            }
        }
        uasort($foods, fn ($a, $b) => [$b['own'], $b['sold'], count($b['rows'])] <=> [$a['own'], $a['sold'], count($a['rows'])]);

        return $foods;
    }

    /** The months that stand out, or null when the price hardly moves over the year. */
    private static function months(array $f): ?array
    {
        $s = array_filter($f['season'] ?? []);
        if (count($s) < 10 || max($s) - min($s) < 8) {
            return null;
        }
        $month = fn (int $m) => Carbon::create(2026, $m, 1)->format('F');
        [$hi, $lo] = [array_search(max($s), $s, true), array_search(min($s), $s, true)];

        return ['best' => $month($hi), 'more' => max($s) - 100, 'worst' => $month($lo), 'less' => 100 - min($s), 'hi' => $hi, 'gain' => (int) round(max($s) / min($s) * 100 - 100)];
    }

    public function page(array $q): array
    {
        $out = ['title' => 'Food prices', 'intro' => 'What food costs in shops and markets near you, and the months in which it usually sells dearest.', 'blocks' => []];
        if (! $this->keys()) {
            $out['blocks'][] = ['type' => 'note', 'level' => 'warning', 'title' => 'No prices for your country yet', 'text' => 'Nobody publishes town prices there that we may use. Write down prices you see under Market prices, and we compare them for you.'];

            return $out;
        }
        $foods = $this->foods();
        if ($foods === null) {
            return $out;
        }
        if (! $foods) {
            $out['blocks'][] = ['type' => 'note', 'level' => 'warning', 'title' => 'No recent prices', 'text' => 'The last prices for your country are more than '.config('live.prices.months').' months old, so we do not show them.'];

            return $out;
        }
        $k = isset($foods[$q['food'] ?? '']) ? $q['food'] : array_key_first($foods);
        $f = $foods[$k];
        $out['choice'] = ['name' => 'food', 'label' => 'Food', 'value' => $k, 'options' => array_map(fn ($k) => [$k, self::name($foods[$k])], array_keys($foods))];
        $home = Live::home();
        $rows = array_map(fn ($r) => $r + [7 => $home ? Live::km($home[0], $home[1], $r[1], $r[2]) : null], $f['rows']);
        $usd = array_column($rows, 6);
        sort($usd);
        $mid = $usd ? $usd[intdiv(count($usd), 2)] : 0;
        $close = array_filter($rows, fn ($r) => $r[7] === null || $r[7] <= 250);
        usort($close, fn ($a, $b) => $b[6] <=> $a[6]);
        $last = $rows ? Carbon::parse(max(array_column($rows, 3))) : null;
        $m = self::months($f);
        $money = fn (float $v) => '$'.number_format($v, 2);
        $out['blocks'][] = ['type' => 'stats', 'items' => array_values(array_filter([
            $rows ? ['label' => 'Usual price', 'value' => $money($mid), 'hint' => 'For '.self::unit($f['unit']).', in '.count($rows).' '.(count($rows) === 1 ? 'town' : 'towns'), 'level' => null] : null,
            count($close) > 1 ? ['label' => 'Dearest within 250 km', 'value' => $money($close[0][6]), 'hint' => $close[0][0].($close[0][7] !== null ? ', '.round($close[0][7]).' km' : ''), 'level' => null] : null,
            $m ? ['label' => 'Usually dearest in', 'value' => $m['best'], 'hint' => $m['more'].'% above the year. Cheapest in '.$m['worst'], 'level' => null] : null,
            ['label' => 'Newest price', 'value' => $last?->format('M Y') ?? 'None lately', 'hint' => ! $last ? 'The pattern of past years still helps' : ($last->lt(today()->subMonths(4)) ? 'Some months old: ask before you travel' : 'Collected each month'), 'level' => ! $last || $last->lt(today()->subMonths(4)) ? 'warning' : null],
        ]))];
        if ($f['season'] && count(array_filter($f['season'])) >= 10) {
            $out['blocks'][] = ['type' => 'bars', 'title' => 'The price through the year', 'max' => max(array_filter($f['season'])), 'base' => 100, 'items' => array_map(fn ($i, $v) => ['label' => Carbon::create(2026, $i, 1)->format('M'), 'value' => $v ?? 0], array_keys($f['season']), $f['season']),
                'text' => '100 is the average of the year. Worked out from '.$f['years'].' years of prices.'.($m && $m['gain'] >= 15 ? " Waiting from {$m['worst']} to {$m['best']} paid about {$m['gain']}% more, before the cost of storing and what insects and damp take." : ' It moves little, so storing to wait for a better price seldom pays.')];
        }
        usort($rows, fn ($a, $b) => $home ? $a[7] <=> $b[7] : $b[6] <=> $a[6]);
        $rows && $out['blocks'][] = ['type' => 'list', 'title' => $home ? 'Towns nearest to you' : 'Prices by town', 'icon' => 'store', 'rows' => array_map(function ($r) use ($mid, $money) {
            $away = (int) round($r[6] / max(.001, $mid) * 100 - 100);

            return ['title' => $r[0], 'text' => ($r[7] !== null ? round($r[7]).' km away. ' : '').Carbon::parse($r[3])->format('F Y').($r[5] !== 'USD' ? ', '.number_format($r[4], 2)." {$r[5]}" : '').(abs($away) >= 5 ? '. '.abs($away).'% '.($away > 0 ? 'above' : 'below').' the usual' : ''), 'value' => $money($r[6]), 'level' => $away >= 10 ? 'good' : null];
        }, array_slice($rows, 0, 12))];
        $out['blocks'][] = ['type' => 'note', 'level' => null, 'title' => 'This is what shoppers pay', 'text' => 'A shop or trader pays you less, because they carry the cost of transport, stock and waste. Use it to compare towns and months, and to open the talk about price.'];

        return $out;
    }

    public function findings(): array
    {
        $done = [];
        foreach (array_filter($this->foods() ?? [], fn ($f) => $f['own']) as $k => $f) {
            $m = self::months($f);
            $who = self::grownFrom($f['food'])[0];
            if ($m && $m['gain'] >= 15 && ! isset($done[$who])) {
                $done[$who] = ['theme' => 'money', 'level' => 'info', 'title' => "{$f['food']} usually sells best in {$m['best']}", 'why' => "Over {$f['years']} years it was {$m['more']}% above the year's average then, and {$m['less']}% below it in {$m['worst']}.", 'do' => 'If you can keep it dry and free of insects, hold some back for the better months. Count the cost of storing first.', 'url' => '/admin/prices?food='.urlencode($k), 'link' => 'See the prices'];
            }
        }

        return array_slice(array_values($done), 0, 3);
    }

    public function facts(): ?array
    {
        $home = Live::home();
        $out = [];
        foreach (array_slice($this->foods() ?? [], 0, 8) as $f) {
            $rows = $f['rows'];
            $home && usort($rows, fn ($a, $b) => Live::km($home[0], $home[1], $a[1], $a[2]) <=> Live::km($home[0], $home[1], $b[1], $b[2]));
            $m = self::months($f);
            $out[] = ['food' => self::name($f), 'nearest_towns_usd' => array_map(fn ($r) => "{$r[0]} {$r[6]} ({$r[3]})", array_slice($rows, 0, 4)), 'usually_dearest' => $m['best'] ?? null, 'usually_cheapest' => $m['worst'] ?? null];
        }

        return $out ?: null;
    }
}
