<?php

namespace App\Http\Controllers;

use App\Services\AddressSearch;
use App\Services\Weather\Weather;
use App\Support\Access;
use App\Support\CurrentFarm;
use App\Support\Place;
use Illuminate\Http\Request;

/** Where the farm is: its address, and its pin on the map. */
class PlaceController extends Controller
{
    public function __construct(private CurrentFarm $at) {}

    public function show()
    {
        abort_unless($this->at->allows('settings'), 403);
        $f = $this->at->farm;

        return ['region' => $f->region, 'street' => $f->street, 'latitude' => $f->latitude === null ? null : (float) $f->latitude, 'longitude' => $f->longitude === null ? null : (float) $f->longitude,
            'weather' => $f->weather_place, 'start' => self::start($f), 'map' => config('maps.on') && app(Access::class)->has('map')];
    }

    /** Where the map opens before there is a pin: the district, or the whole country. */
    public static function start($farm): array
    {
        $p = Place::point($farm->region, $farm->country);
        [$lat, $lon] = explode(',', $p['key'] ?? '-19.00,29.80');

        return ['lat' => (float) $lat, 'lon' => (float) $lon, 'zoom' => $p ? 10 : 5];
    }

    public function find(Request $request, AddressSearch $search)
    {
        abort_unless($this->at->allows('settings'), 403);

        return $search->find($request->validate(['q' => 'required|string|min:3|max:200'])['q'], $this->at->farm);
    }

    public function save(Request $request)
    {
        abort_unless($this->at->allows('settings'), 403);
        $d = $request->validate(['region' => 'nullable|string|max:120', 'street' => 'nullable|string|max:200',
            'latitude' => 'nullable|required_with:longitude|numeric|between:-90,90', 'longitude' => 'nullable|required_with:latitude|numeric|between:-180,180']);
        $f = $this->at->farm;
        $f->update($d);
        // The rainfall region follows the district, unless it was already chosen for this district.
        if (($f->wasChanged('region') || ! $f->zone) && ($zone = Place::zone($f->region) ?? ($f->latitude !== null ? Place::zone(Place::nearest((float) $f->latitude, (float) $f->longitude)) : null))) {
            $f->update(['zone' => $zone]);
        }
        if ($f->weather_key && app(Access::class)->has('weather')) {
            Weather::get($f->weather_key); // fetched now, so it is ready when they look
        }
        $say = 'Saved.'.($f->weather_place && app(Access::class)->has('weather') ? ' Your weather comes from '.$f->weather_place.'.' : '');

        return $request->is('api/*') ? ['ok' => true, 'message' => $say] + $this->show() : redirect('/admin/settings')->with('ok', $say);
    }
}
