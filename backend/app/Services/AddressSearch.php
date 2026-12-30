<?php

namespace App\Services;

use App\Models\Farm;
use App\Support\Place;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/** Finds a typed address on the map. Asked once for each address, then remembered. */
class AddressSearch
{
    /** @return array{exact: bool, places: list<array{name: string, about: string, lat: float, lon: float}>} */
    public function find(string $text, ?Farm $farm): array
    {
        $parts = array_values(array_filter(array_map('trim', explode(',', preg_replace('/\s+/', ' ', $text)))));
        $country = $farm?->country ?: 'ZW';
        // A plot or stand is seldom on a map. Its road, suburb or town is, so we look for less and less.
        for ($i = 0; $i < min(3, count($parts)); $i++) {
            if ($found = $this->ask(implode(', ', array_slice($parts, $i)), $country, $farm)) {
                return ['exact' => $i === 0, 'places' => $found];
            }
        }
        $p = Place::find($text, $country);

        return ['exact' => false, 'places' => $p ? [['name' => $p[2], 'about' => 'Town or district', 'lat' => $p[0], 'lon' => $p[1]]] : []];
    }

    private function ask(string $q, string $country, ?Farm $farm): array
    {
        if (! config('maps.on') || mb_strlen($q) < 3) {
            return [];
        }
        $key = 'address:'.sha1(mb_strtolower($q).$country);
        if (is_array($known = Cache::get($key))) {
            return $known;
        }
        try {
            // Results near the farm's district come first. Only the district's middle is sent, never the pin.
            $near = Place::point($farm?->region, $country);
            [$lat, $lon] = $near ? explode(',', $near['key']) : [null, null];
            $r = Http::timeout(8)->withUserAgent(config('farm.brand').'/1.0')->get(config('maps.search'), array_filter(['q' => $q, 'limit' => 8, 'lang' => 'en', 'lat' => $lat, 'lon' => $lon], fn ($v) => $v !== null));
        } catch (\Illuminate\Http\Client\ConnectionException) {
            return [];
        }
        if (! $r->ok()) {
            return [];
        }
        $out = collect($r->json('features') ?? [])->filter(fn ($f) => is_numeric($f['geometry']['coordinates'][0] ?? null) && is_numeric($f['geometry']['coordinates'][1] ?? null))->map(function ($f) use ($country) {
            $p = $f['properties'] ?? [];
            $name = $p['name'] ?? trim(($p['housenumber'] ?? '').' '.($p['street'] ?? ''));
            $about = array_unique(array_filter([$p['street'] ?? null, $p['district'] ?? null, $p['city'] ?? null, $p['county'] ?? null, $p['state'] ?? null, $p['country'] ?? null], fn ($v) => $v && $v !== $name));

            return ['name' => $name ?: ($about ? reset($about) : 'Unnamed place'), 'about' => implode(', ', array_slice($about, -4)), 'lat' => round((float) $f['geometry']['coordinates'][1], 6), 'lon' => round((float) $f['geometry']['coordinates'][0], 6), 'home' => ($p['countrycode'] ?? null) === $country];
        });
        // The farm's own country first, and other countries only when it has nothing.
        $home = $out->where('home', true);
        $out = ($home->isNotEmpty() ? $home : $out)->unique(fn ($p) => $p['name'].$p['about'])->take(6)->map(fn ($p) => array_diff_key($p, ['home' => 1]))->values()->all();
        Cache::put($key, $out, now()->addDays($out ? 30 : 1));

        return $out;
    }
}
