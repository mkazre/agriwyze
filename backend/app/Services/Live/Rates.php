<?php

namespace App\Services\Live;

use App\Models\ExchangeRate;
use App\Support\CurrentFarm;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/** Today's exchange rates, used on invoices and payments. A rate the farm wrote down itself on the same day or later wins. */
class Rates
{
    public function keys(): array
    {
        return ['rates'];
    }

    public function fetch(): array
    {
        $ask = fn (array $more) => Http::withUserAgent('Agriwyze/1.0')->connectTimeout(10)->timeout(20)
            ->get(config('live.rates.url'), ['base' => 'USD', 'quotes' => implode(',', array_diff(array_keys(config('live.rates.names')), ['USD']))] + $more)->throw()->json();
        $now = ['USD' => [1.0, today()->toDateString()]];
        foreach ($ask([]) as $r) {
            $r['rate'] > 0 && $now[$r['quote']] = [(float) $r['rate'], $r['date']];
        }
        if (count($now) < 3) {
            throw new \RuntimeException('The list of rates is empty.');
        }
        $past = [];
        foreach ($ask(['from' => today()->subDays(91)->toDateString(), 'group' => 'week']) as $r) {
            $r['rate'] > 0 && $past[$r['quote']][$r['date']] = (float) $r['rate'];
        }

        return ['now' => $now, 'past' => $past];
    }

    /** Old rates are worse than none: a week is the limit. */
    private static function held(): ?array
    {
        $d = Live::get('rates');
        $new = $d ? max(array_map(fn ($r) => $r[1], array_diff_key($d['now'], ['USD' => 1]))) : null;

        return $new && $new >= today()->subDays(7)->toDateString() ? $d : null;
    }

    private static function short(float $v): float
    {
        return $v == 0 ? 0.0 : round($v, max(2, 5 - (int) floor(log10(abs($v)))));
    }

    /** The worth of one unit of each currency in the farm's own money: [code => [rate, date]]. */
    public static function all(): array
    {
        $base = app(CurrentFarm::class)->farm->currency ?: 'USD';
        $out = [];
        $d = Live::has('rates') ? self::held() : null;
        if ($d && isset($d['now'][$base])) {
            foreach ($d['now'] as $code => [$v, $date]) {
                $code !== $base && $out[$code] = [self::short($d['now'][$base][0] / $v), max($date, $code === 'USD' ? $d['now'][$base][1] : ''), false];
            }
        }
        foreach (ExchangeRate::latest('date')->latest('id')->get()->unique('currency') as $own) {
            if ($own->currency !== $base && $own->date->toDateString() >= ($out[$own->currency][1] ?? '')) {
                $out[$own->currency] = [(float) $own->rate, $own->date->toDateString(), true];
            }
        }

        return $out;
    }

    public static function today(string $code): ?float
    {
        return self::all()[$code][0] ?? null;
    }

    /** Percent the currency gained or lost against the farm's money in about a month. */
    private static function moved(array $d, string $code, string $base): ?float
    {
        $then = today()->subDays(30)->toDateString();
        $at = fn (string $c) => $c === 'USD' ? 1.0 : (collect($d['past'][$c] ?? [])->filter(fn ($v, $day) => $day <= $then)->last());
        [$a, $b] = [$at($code), $at($base)];

        return $a && $b ? round((($d['now'][$base][0] / $d['now'][$code][0]) / ($b / $a) - 1) * 100, 1) : null;
    }

    public function page(array $q): array
    {
        $base = app(CurrentFarm::class)->farm->currency ?: 'USD';
        $names = config('live.rates.names');
        $out = ['title' => 'Exchange rates', 'intro' => 'Today\'s rates against your own money. They fill in by themselves on invoices and payments in another currency.', 'blocks' => []];
        $d = self::held();
        if (! $d || ! isset($d['now'][$base])) {
            if ($d) {
                $out['blocks'][] = ['type' => 'note', 'level' => 'warning', 'title' => "We have no rates for {$base}", 'text' => 'Type your rates in the list of exchange rates.'];
            }

            return $out;
        }
        $all = self::all();
        $rows = [];
        foreach (array_unique([...config('live.rates.main'), ...array_keys($names)]) as $code) {
            if ($code === $base || ! isset($all[$code])) {
                continue;
            }
            [$v, $date, $own] = $all[$code];
            $m = $own ? null : self::moved($d, $code, $base);
            // The larger number reads easier: 26.46 ZWG for a dollar, not 0.0378 dollar for a ZWG.
            $big = $v < 1 ? '1 '.$base.' = '.self::show(1 / $v)." {$code}" : "1 {$code} = ".self::show($v)." {$base}";
            $rows[] = ['title' => $names[$code] ?? $code, 'text' => ($own ? 'Your own rate, ' : '').Carbon::parse($date)->format('j M Y').($m !== null && abs($m) >= .5 ? '. '.abs($m).'% '.($m > 0 ? 'stronger' : 'weaker').' than a month ago' : ''), 'value' => $big, 'level' => null];
        }
        $out['blocks'][] = ['type' => 'convert', 'title' => 'Work out an amount', 'base' => $base, 'rates' => [$base => 1] + array_map(fn ($r) => $r[0], array_intersect_key(array_replace(array_flip(config('live.rates.main')), $all), $all))];
        if ($hint = $this->hint($d, $base)) {
            $out['blocks'][] = ['type' => 'note', 'level' => 'good', 'title' => $hint['title'], 'text' => "{$hint['why']} {$hint['do']}"];
        }
        $out['blocks'][] = ['type' => 'list', 'title' => 'Rates today', 'icon' => 'wallet', 'rows' => array_slice($rows, 0, 9)];
        if (count($rows) > 9) {
            $out['blocks'][] = ['type' => 'list', 'title' => 'More currencies', 'icon' => 'wallet', 'fold' => true, 'rows' => array_slice($rows, 9)];
        }
        $out['blocks'][] = ['type' => 'note', 'level' => null, 'title' => 'Official middle rates', 'text' => 'Banks and money changers add their own margin, and the street can differ. If you agreed another rate, type it on the invoice. For tax, use the rate your tax office publishes.'];

        return $out;
    }

    private static function show(float $v): string
    {
        return number_format($v, $v >= 1000 ? 0 : ($v >= 10 ? 2 : 4));
    }

    /** When the rand moved, so did the price of what comes from there. */
    private function hint(array $d, string $base): ?array
    {
        $m = $base !== 'ZAR' && isset($d['now']['ZAR']) ? self::moved($d, 'ZAR', $base) : null;

        return $m !== null && $m <= -3 ? ['title' => 'The rand is '.abs($m).'% weaker than a month ago', 'why' => 'Feed, seed and spares from South Africa cost you less in your own money.', 'do' => 'Ask for new quotes before you buy what you will need this season.'] : null;
    }

    public function findings(): array
    {
        $base = app(CurrentFarm::class)->farm->currency ?: 'USD';
        $d = self::held();
        $h = $d && isset($d['now'][$base]) ? $this->hint($d, $base) : null;

        return $h ? [['theme' => 'money', 'level' => 'info', 'url' => '/admin/rates', 'link' => 'See the rates'] + $h] : [];
    }

    public function facts(): ?array
    {
        $all = array_intersect_key(self::all(), array_flip(config('live.rates.main')));

        return $all ? ['worth_of_one_unit_in' => app(CurrentFarm::class)->farm->currency] + array_map(fn ($r) => $r[0], $all) : null;
    }
}
