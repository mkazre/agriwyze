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

    public function lead(Request $request)
    {
        Lead::create($request->validate(['name' => 'required|string|max:120', 'contact' => 'required|string|max:190', 'farming' => 'nullable|string|max:190']));

        return back()->with('ok', 'Thank you. We will contact you before launch.');
    }
}
