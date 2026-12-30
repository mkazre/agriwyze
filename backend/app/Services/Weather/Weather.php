<?php

namespace App\Services\Weather;

use App\Jobs\FetchWeather;
use App\Models\Farm;
use App\Models\WeatherPoint;
use App\Support\Access;
use App\Support\CurrentFarm;

/** The weather of the current farm. Pages never wait for it: old weather is shown while new weather is fetched. */
class Weather
{
    private ?string $key = null;

    private ?WeatherPoint $point = null;

    private ?Forecast $forecast = null;

    private ?History $history = null;

    public function __construct(private CurrentFarm $at) {}

    public function on(): bool
    {
        return $this->at->farm && app(Access::class)->has('weather');
    }

    private function point(): ?WeatherPoint
    {
        $key = $this->on() ? $this->at->farm->weather_key : null;
        if (! $key || $key !== $this->key) {
            [$this->key, $this->point, $this->forecast, $this->history] = [$key, $key ? self::get($key) : null, null, null];
        }

        return $this->point;
    }

    /** What we hold for a point, asking for newer weather in the background when it is time. */
    public static function get(string $key): WeatherPoint
    {
        $p = WeatherPoint::firstOrCreate(['key' => $key]);
        $old = ! $p->expires_at?->isFuture() || ! $p->history_at?->gt(now()->subWeek());
        if ($old && config('weather.on') && config('weather.contact')
            // Two visitors at once send one request, and a failing service gets a rest.
            && WeatherPoint::whereKey($key)->where(fn ($q) => $q->whereNull('tried_at')->orWhere('tried_at', '<', now()->subMinutes(20)))->update(['tried_at' => now()])) {
            FetchWeather::dispatch($key);
            config('queue.default') === 'sync' && $p->refresh();
        }

        return $p;
    }

    public function forecast(): ?Forecast
    {
        $p = $this->point();
        // Two days is the limit: an old forecast is worse than none.
        if (! $p?->forecast || $p->forecast_at->lt(now()->subHours(48))) {
            return null;
        }
        $f = $this->forecast ??= new Forecast($p->forecast, $p->forecast_at);

        return count($f->days) >= 2 ? $f : null;
    }

    public function history(): ?History
    {
        $p = $this->point();

        return $p?->history ? $this->history ??= new History($p->history) : null;
    }

    public function place(): ?string
    {
        return $this->at->farm?->weather_place;
    }

    /** Facts for the AI: short, and only numbers we hold. */
    public function facts(): ?array
    {
        $f = $this->forecast();
        $h = $this->history();
        if (! $f && ! $h) {
            return null;
        }
        $so = $h?->soFar();

        return array_filter([
            'forecast' => $f ? array_map(fn ($d) => $d['date']->format('D j M').': '.round($d['min']).' to '.round($d['max']).' °C, rain '.$d['rain'].' mm, damp '.round($d['rh']).'%, wind up to '.round($d['wind']).' km/h', $f->days) : null,
            'last_30_days' => $h ? ['until' => $h->end->toDateString(), 'rain_mm' => round(array_sum($h->last('rain', 30))), 'warmest' => max($h->last('max', 30)), 'coldest' => min($h->last('min', 30))] : null,
            'rain_this_season' => $so ? ['since' => $so['from']->toDateString(), 'until' => $so['to']->toDateString(), 'mm' => round($so['mm']), 'usual_mm' => round($so['usual'])] : null,
        ]);
    }

    public static function forgetOld(): void
    {
        WeatherPoint::where('updated_at', '<', now()->subDays(60))->whereNotIn('key', Farm::whereNotNull('weather_key')->select('weather_key'))->delete();
    }
}
