<?php

namespace App\Services\Weather;

use Illuminate\Support\Carbon;

/** Turns the raw forecast into hours and days in the farm's own time. */
class Forecast
{
    /** @var list<array{at: Carbon, step: int, temp: float, rh: float, wind: float, from: ?float, cloud: float, rain: float, max: float, min: float, dew: float}> */
    public array $hours = [];

    /** @var list<array{date: Carbon, max: float, min: float, rain: float, wind: float, rh: float, cloud: float, et0: float, icon: string, whole: bool}> */
    public array $days = [];

    public function __construct(array $raw, public ?Carbon $madeAt = null)
    {
        [$lon, $lat, $alt] = $raw['geometry']['coordinates'] + [0, 0, 1000];
        foreach ($raw['properties']['timeseries'] ?? [] as $x) {
            $now = $x['data']['instant']['details'];
            $one = $x['data']['next_1_hours']['details'] ?? null;
            $six = $x['data']['next_6_hours']['details'] ?? null;
            $at = Carbon::parse($x['time'])->setTimezone(config('app.timezone'));
            $step = $one ? 1 : 6;
            // The last lines have no "next hours", and the past is of no use.
            if ((! $one && ! $six) || ! isset($now['air_temperature'], $now['relative_humidity']) || $at->copy()->addHours($step)->isPast()) {
                continue;
            }
            $t = (float) $now['air_temperature'];
            $this->hours[] = ['at' => $at, 'step' => $step, 'temp' => $t, 'rh' => (float) $now['relative_humidity'], 'wind' => ($now['wind_speed'] ?? 0) * 3.6, 'from' => isset($now['wind_from_direction']) ? (float) $now['wind_from_direction'] : null, 'cloud' => (float) ($now['cloud_area_fraction'] ?? 50),
                'rain' => (float) (($one ?? $six)['precipitation_amount'] ?? 0), 'max' => max($t, $one ? $t : ($six['air_temperature_max'] ?? $t)), 'min' => min($t, $one ? $t : ($six['air_temperature_min'] ?? $t)),
                'dew' => (float) ($now['dew_point_temperature'] ?? $t - (100 - $now['relative_humidity']) / 5)];
        }
        foreach (collect($this->hours)->groupBy(fn ($h) => $h['at']->toDateString()) as $date => $h) {
            $covered = $h->sum('step');
            $day = Carbon::parse($date);
            if ($covered < 12 && ! $day->isToday()) {
                continue;
            }
            $avg = fn (string $k) => $h->sum(fn ($x) => $x[$k] * $x['step']) / $covered;
            [$max, $min, $cloud, $rain] = [$h->max('max'), $h->min('min'), $avg('cloud'), round($h->sum('rain'), 1)];
            $sun = (0.25 + 0.5 * (1 - $cloud / 100)) * Agro::sun($lat, $day->dayOfYear);
            $this->days[] = ['date' => $day, 'max' => $max, 'min' => $min, 'rain' => $rain, 'wind' => $h->max('wind'), 'rh' => $avg('rh'), 'cloud' => $cloud,
                'et0' => Agro::et0($max, $min, Agro::vapour($avg('dew')), $avg('wind') / 3.6 * 0.748, $sun, (float) $alt, $lat, $day->dayOfYear),
                'icon' => $rain >= 1 ? 'rain' : ($cloud < 45 ? 'sun' : 'cloud'), 'whole' => ! $day->isToday()];
        }
    }

    /** Hours fit for spraying, joined into blocks. Only the first days are known by the hour. */
    public function spray(): array
    {
        $c = config('weather.spray');
        $out = [];
        $hours = array_values(array_filter($this->hours, fn ($h) => $h['step'] === 1));
        foreach ($hours as $i => $h) {
            $after = array_slice($hours, $i, $c['dry_hours'] + 1);
            $d = Agro::delta($h['temp'], $h['rh']);
            $ok = $h['at']->hour >= 5 && $h['at']->hour < 18 && $h['wind'] >= $c['wind'][0] && $h['wind'] <= $c['wind'][1] && $h['temp'] <= $c['max_temp']
                && $d >= $c['delta'][0] && $d <= $c['delta'][1] && count($after) > $c['dry_hours'] && array_sum(array_column($after, 'rain')) < 0.3;
            if (! $ok) {
                continue;
            }
            $last = array_key_last($out);
            if ($last !== null && $out[$last]['to']->equalTo($h['at'])) {
                $out[$last]['to'] = $h['at']->copy()->addHour();
            } else {
                $out[] = ['from' => $h['at']->copy(), 'to' => $h['at']->copy()->addHour()];
            }
        }

        return array_values(array_filter($out, fn ($b) => $b['from']->diffInHours($b['to']) >= 2));
    }

    /** The last moment known by the hour. */
    public function hourlyUntil(): ?Carbon
    {
        return collect($this->hours)->where('step', 1)->last()['at'] ?? null;
    }

    public function rain(int $days, int $from = 0): float
    {
        return array_sum(array_column(array_slice($this->days, $from, $days), 'rain'));
    }
}
