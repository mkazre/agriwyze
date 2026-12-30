<?php

namespace App\Http\Controllers;

use App\Models\Plot;
use App\Services\Live\Field;
use App\Services\Live\Live;
use App\Support\Access;
use App\Support\CurrentFarm;
use Illuminate\Http\Request;

/** Soil, fields from above, fires, food prices and exchange rates. One shape for the website and the phone. */
class LandController extends Controller
{
    public function __construct(private CurrentFarm $at) {}

    public function show(Request $request, string $part)
    {
        // The money section stays with the people who may see it, on the phone too.
        abort_unless($part !== 'rates' || $this->at->allows('finance'), 403);
        $q = $request->validate(['plot' => 'nullable|integer', 'food' => 'nullable|string|max:150', 'pin' => 'nullable|boolean']);
        $d = ['part' => $part] + Live::part($part)->page($q) + ['spots' => null, 'spot' => null, 'choice' => null, 'needs' => null, 'loose' => false];
        $d['settings'] = $this->at->allows('settings');
        if ($d['spots'] !== null) {
            $d['pin'] = $this->at->allows('production') ? $this->form($d['spot']) : null;
            $d['needs'] ??= $d['spots'] ? null : 'field';
        }
        // Nothing yet, and nothing the farmer must do first: it is on its way.
        $d['waiting'] = ! $d['blocks'] && ! $d['needs'];

        return $request->is('api/*') ? $d : view('admin.live', $d);
    }

    /** What the "pin a field" form needs. */
    private function form(?array $spot): array
    {
        $home = Live::home();
        $start = PlaceController::start($this->at->farm);

        return ['fields' => Plot::whereIn('kind', ['field', 'orchard', 'greenhouse', 'other'])->orWhereNotNull('latitude')->orderBy('name')->get(['id', 'name', 'hectares', 'latitude', 'longitude'])->all(), 'plot' => $spot['id'] ?? 0,
            'start' => $home && $home[2] ? ['lat' => $home[0], 'lon' => $home[1], 'zoom' => 15] : $start, 'map' => config('maps.on') && app(Access::class)->has('map')];
    }

    public function pin(Request $request)
    {
        $can = app(Access::class);
        abort_unless($can->has('soil') || $can->has('satellite'), 403);
        $d = $request->validate(['part' => 'required|in:soil,satellite', 'plot' => ['nullable', 'integer', CurrentFarm::owns(Plot::class)], 'name' => 'required_without:plot|nullable|string|max:255', 'hectares' => 'nullable|numeric|min:0.01|max:100000',
            'latitude' => 'nullable|required_with:longitude|numeric|between:-90,90', 'longitude' => 'nullable|required_with:latitude|numeric|between:-180,180']);
        $has = isset($d['latitude'], $d['longitude']);
        $plot = ($d['plot'] ?? null) ? Plot::findOrFail($d['plot']) : null;
        if (! $has && ! $plot) {
            return $this->say($request, $d['part'], null, 'Put the pin in the middle of the field first.', true);
        }
        if ($has && $plot?->latitude === null) {
            $can->need('pins');
        }
        $plot ??= new Plot(['kind' => 'field', 'name' => $d['name']]);
        $plot->fill(['latitude' => $d['latitude'] ?? null, 'longitude' => $d['longitude'] ?? null] + (isset($d['hectares']) ? ['hectares' => $d['hectares']] : []))->save();
        if ($has) {
            // Asked for now, so it is ready when they look.
            $spot = collect(Field::spots())->firstWhere('id', $plot->id);
            foreach (['soil' => \App\Services\Live\Soil::class, 'satellite' => Field::class] as $f => $class) {
                $can->has($f) && ($f === 'soil' || ($spot['ha'] ?? 1) >= config('live.field.min_ha')) && Live::get($class::key($spot));
            }
        }

        return $this->say($request, $d['part'], $has ? $plot->id : null, $has ? "{$plot->name} is pinned." : "The pin of {$plot->name} is removed.");
    }

    private function say(Request $request, string $part, ?int $plot, string $text, bool $bad = false)
    {
        if ($request->is('api/*')) {
            return $bad ? response()->json(['message' => $text], 422) : ['ok' => true, 'message' => $text, 'plot' => $plot];
        }

        return $bad ? back()->withInput()->withErrors(['latitude' => $text]) : redirect("/admin/{$part}".($plot ? "?plot={$plot}" : ''))->with('ok', $text);
    }
}
