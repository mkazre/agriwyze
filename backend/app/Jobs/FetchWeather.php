<?php

namespace App\Jobs;

use App\Models\WeatherPoint;
use App\Services\Weather\History;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Gets the forecast and the past weather of one point. Only the rounded point is sent.
 * If a service is down we keep what we have and try again later.
 */
class FetchWeather implements ShouldQueue
{
    use Queueable;

    public int $timeout = 90;

    public int $tries = 1;

    public function __construct(public string $key) {}

    public function handle(): void
    {
        $p = WeatherPoint::find($this->key);
        if (! $p || ! config('weather.on') || ! config('weather.contact')) {
            return;
        }
        foreach (['forecast', 'history'] as $what) {
            try {
                $this->$what($p);
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    private function forecast(WeatherPoint $p): void
    {
        if ($p->expires_at?->isFuture()) {
            return;
        }
        [$lat, $lon] = $p->spot();
        // The service asks who is calling, and to be asked only for what is new.
        $r = Http::withUserAgent('Agriwyze/1.0 '.config('weather.contact'))->withHeaders(array_filter(['If-Modified-Since' => $p->forecast ? $p->modified : null]))->timeout(20)->get(config('weather.forecast'), ['lat' => $lat, 'lon' => $lon]);
        $until = rescue(fn () => Carbon::parse($r->header('Expires')), now(), false)->max(now()->addHour());
        if ($r->status() === 304) {
            $p->update(['expires_at' => $until, 'forecast_at' => now()]);
        } elseif ($r->successful() && count($r->json('properties.timeseries') ?? []) > 10) {
            $p->update(['forecast' => $r->json(), 'forecast_at' => now(), 'expires_at' => $until, 'modified' => $r->header('Last-Modified') ?: null]);
        } else {
            $r->throw();
        }
    }

    private function history(WeatherPoint $p): void
    {
        if ($p->history_at?->gt(now()->subWeek())) {
            return;
        }
        [$lat, $lon] = $p->spot();
        $r = Http::timeout(45)->get(config('weather.history'), ['parameters' => 'T2M_MAX,T2M_MIN,PRECTOTCORR,RH2M,WS2M,ALLSKY_SFC_SW_DWN', 'community' => 'AG', 'latitude' => $lat, 'longitude' => $lon, 'format' => 'JSON',
            'start' => (today()->year - config('weather.years')).'0101', 'end' => today()->subDay()->format('Ymd')])->throw();
        if ($d = History::pack($r->json())) {
            $p->update(['history' => $d, 'history_at' => now()]);
        }
    }
}
