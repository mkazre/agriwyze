<?php

namespace App\Http\Controllers;

use App\Models\Cycle;
use App\Models\Farm;
use App\Models\Lead;
use App\Services\CycleMetrics;
use App\Support\CurrentFarm;
use App\Support\Tools;
use Illuminate\Http\Request;

class SiteController extends Controller
{
    public function home()
    {
        return view('site.home', ['groups' => collect(config('enterprises.types'))->groupBy('group', true), 'tools' => Tools::all(), 'packages' => \App\Models\Package::where('public', true)->orderBy('sort')->get()]);
    }

    public function packages()
    {
        return view('site.packages', ['packages' => \App\Models\Package::where('public', true)->orderBy('sort')->get(), 'groups' => \App\Support\Catalog::features(), 'limits' => \App\Support\Catalog::limits()]);
    }

    public function features()
    {
        return view('site.features', ['features' => collect(config('features'))->groupBy('surface')]);
    }

    public function tool(Request $request, string $key)
    {
        $tool = Tools::all()[$key] ?? abort(404);

        return view('site.tool', ['key' => $key, 'tool' => $tool, 'result' => Tools::run($key, $request->query())]);
    }

    /** Public batch passport. Only shown when the farmer switches it on, and never shows money. */
    public function passport(string $code, CurrentFarm $current, CycleMetrics $metrics)
    {
        $cycle = Cycle::withoutGlobalScope('farm')->where('passport_code', strtoupper($code))->where('passport_public', true)->firstOrFail();
        $current->set(Farm::findOrFail($cycle->farm_id), 'none');

        return view('site.passport', ['cycle' => $cycle, 'farm' => $current->farm, 'def' => $cycle->definition(), 'clearFrom' => $metrics->clearFrom($cycle), 'treatments' => $cycle->treatments()->orderBy('date')->get(), 'harvests' => $cycle->harvests()->orderBy('date')->get(), 'records' => $cycle->dailyRecords()->count()]);
    }

    /** Every source in one place, so that no other page has to name them. */
    public static function sources(): array
    {
        $extra = [
            'feeding' => fn () => collect(config('feeding.guides'))->pluck('sources')->flatten(1)->map(fn ($s) => $s[0])->push('Usual planning figures, where no local trial was found'),
            'devices' => fn () => collect(config('devices.profiles'))->whereNotNull('source')->map(fn ($d) => $d['name'].': the maker\'s own manual or published format'),
        ];

        return array_map(fn ($s) => ['use' => $s['use'], 'list' => is_string($s['list']) ? $extra[$s['list']]()->unique()->values()->all() : $s['list']], config('sources'));
    }

    /** A bare map for the phone app, which has none of its own. It holds nothing about anyone. */
    public function map(\Illuminate\Http\Request $r)
    {
        abort_unless(config('maps.on'), 404);
        $d = $r->validate(['lat' => 'nullable|numeric|between:-90,90', 'lon' => 'nullable|numeric|between:-180,180', 'zoom' => 'nullable|integer|between:1,18', 'pinned' => 'nullable|boolean']);

        return view('site.map', ['lat' => (float) ($d['lat'] ?? -19), 'lon' => (float) ($d['lon'] ?? 29.8), 'zoom' => (int) ($d['zoom'] ?? 5), 'pinned' => (bool) ($d['pinned'] ?? false)]);
    }

    public function information()
    {
        return view('site.information', ['sources' => self::sources(), 'email' => \App\Models\PlatformSetting::get('email')]);
    }

    public function farmInformation()
    {
        return view('admin.information', ['sources' => self::sources(), 'email' => \App\Models\PlatformSetting::get('email')]);
    }

    public function lead(Request $request)
    {
        Lead::create($request->validate(['name' => 'required|string|max:120', 'contact' => 'required|string|max:190', 'farming' => 'nullable|string|max:190']));

        return back()->with('ok', 'Thank you. We will contact you before launch.');
    }
}
