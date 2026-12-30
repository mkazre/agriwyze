<?php

namespace App\Services\Live;

use App\Jobs\FetchLive;
use App\Models\Farm;
use App\Models\LiveData;
use App\Models\Plot;
use App\Support\Access;
use App\Support\CurrentFarm;
use Throwable;

/** The one door to open data. Pages only read what we hold; newer data is fetched in the background. */
class Live
{
    /** feature => who knows about it. The part before ":" in a key names the same class. */
    public const PARTS = ['soil' => Soil::class, 'satellite' => Field::class, 'fires' => Fires::class, 'prices' => Prices::class, 'rates' => Rates::class];

    private const KEYS = ['soil' => Soil::class, 'field' => Field::class, 'fires' => Fires::class, 'prices' => Prices::class, 'rates' => Rates::class];

    public function __construct(private CurrentFarm $at) {}

    public static function has(string $part): bool
    {
        $at = app(CurrentFarm::class);

        return $at->farm && $at->farm->kind !== 'platform' && app(Access::class)->has($part) && ($part !== 'rates' || $at->allows('finance'));
    }

    public static function part(string $part): object
    {
        return app(self::PARTS[$part]);
    }

    /** What we hold, asking for newer data when it is time. */
    public static function get(string $key): ?array
    {
        $row = LiveData::firstOrCreate(['key' => $key]);
        $hours = config('live.hours')[strtok($key, ':')];
        if (config('live.on') && ! $row->fetched_at?->gt(now()->subHours($hours))
            // Two visitors at once send one request, and a failing source gets a rest.
            && LiveData::whereKey($key)->where(fn ($q) => $q->whereNull('tried_at')->orWhere('tried_at', '<', now()->subMinutes(20)))->update(['tried_at' => now()])) {
            FetchLive::dispatch($key);
            config('queue.default') === 'sync' && $row->refresh();
        }

        return $row->data;
    }

    /** Called by the job. True when there is more to read. */
    public function run(string $key): bool
    {
        $class = self::KEYS[strtok($key, ':')] ?? null;
        if (! $class || ! config('live.on')) {
            return false;
        }
        try {
            $old = LiveData::find($key)?->data;
            $new = app($class)->fetch(substr(strstr($key, ':') ?: ':', 1), $old);
        } catch (Throwable $e) {
            report($e);

            return false;
        }
        $more = (bool) ($new['more'] ?? false);
        unset($new['more']);
        LiveData::updateOrCreate(['key' => $key], ['data' => $new, 'fetched_at' => now(), 'tried_at' => now()]);

        return $more;
    }

    /** @return list<array> what this farm should know now, for Insights and Today */
    public function findings(): array
    {
        $out = [];
        foreach (array_keys(self::PARTS) as $p) {
            if (self::has($p)) {
                // One source with odd data must never close the farmer's front page.
                array_push($out, ...rescue(fn () => self::part($p)->findings(), []));
            }
        }

        return $out;
    }

    /** Dangers for the top of Today. */
    public function urgent(): array
    {
        return array_values(array_filter($this->findings(), fn ($f) => $f['level'] === 'critical'));
    }

    /** Short facts for Agriwyze AI. */
    public function facts(): array
    {
        $out = [];
        foreach (['soil' => 'soil_map_estimate', 'satellite' => 'fields_seen_from_space', 'fires' => 'fires_near_the_farm_last_24_hours', 'prices' => 'food_prices_in_shops_and_markets', 'rates' => 'exchange_rates'] as $p => $name) {
            if (self::has($p) && $f = rescue(fn () => self::part($p)->facts())) {
                $out[$name] = $f;
            }
        }

        return $out;
    }

    /** By the clock, also for people who never open the page. */
    public function refresh(): int
    {
        [$farm, $role] = [$this->at->farm, $this->at->role];
        $keys = [];
        try {
            foreach (Farm::where('kind', '!=', 'platform')->lazyById(200) as $f) {
                $this->at->set($f);
                if (! in_array(app(Access::class)->state(), ['active', 'trial', 'grace'], true)) {
                    continue;
                }
                foreach (self::PARTS as $p => $class) {
                    if (self::has($p)) {
                        foreach (app($class)->keys() as $k) {
                            $keys[$k] = true;
                        }
                    }
                }
                app(Access::class)->forget();
            }
        } finally {
            $this->at->set($farm, $role);
        }
        array_map(fn ($k) => self::get((string) $k), array_keys($keys));
        LiveData::where('updated_at', '<', now()->subDays(60))->where('key', 'not like', 'soil:%')->delete();

        return count($keys);
    }

    /**
     * The spots soil and pictures are read for: each pinned field, and the farm's own pin.
     *
     * @return list<array{id: int, name: string, lat: float, lon: float, ha: ?float}>
     */
    public static function spots(): array
    {
        $farm = app(CurrentFarm::class)->farm;
        $out = Plot::whereNotNull('latitude')->whereNotNull('longitude')->orderBy('name')->get()
            ->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'lat' => (float) $p->latitude, 'lon' => (float) $p->longitude, 'ha' => $p->hectares ?: null])->all();
        if ($farm->latitude !== null && $farm->longitude !== null) {
            $out[] = ['id' => 0, 'name' => 'Farm pin', 'lat' => (float) $farm->latitude, 'lon' => (float) $farm->longitude, 'ha' => null];
        }

        return $out;
    }

    /** The farm's pin, or the middle of its district. [lat, lon, whether it is a pin] */
    public static function home(): ?array
    {
        $f = app(CurrentFarm::class)->farm;
        if ($f->latitude !== null && $f->longitude !== null) {
            return [(float) $f->latitude, (float) $f->longitude, true];
        }

        return $f->weather_key ? [...array_map('floatval', explode(',', $f->weather_key)), false] : null;
    }

    public static function km(float $a, float $o, float $b, float $p): float
    {
        $x = sin(deg2rad($b - $a) / 2) ** 2 + cos(deg2rad($a)) * cos(deg2rad($b)) * sin(deg2rad($p - $o) / 2) ** 2;

        return 12742 * asin(min(1, sqrt($x)));
    }

    /** North, north-east and so on, from the first point to the second. */
    public static function bearing(float $a, float $o, float $b, float $p): float
    {
        return fmod(rad2deg(atan2(sin(deg2rad($p - $o)) * cos(deg2rad($b)), cos(deg2rad($a)) * sin(deg2rad($b)) - sin(deg2rad($a)) * cos(deg2rad($b)) * cos(deg2rad($p - $o)))) + 360, 360);
    }

    public static function side(float $degrees): string
    {
        return ['north', 'north-east', 'east', 'south-east', 'south', 'south-west', 'west', 'north-west'][(int) round($degrees / 45) % 8];
    }
}
