<?php

namespace App\Http\Controllers;

use App\Models\Cycle;
use App\Models\Reminder;
use App\Services\FeedPlan;
use App\Services\Season;
use App\Support\CurrentFarm;
use Illuminate\Http\Request;

/** Feeding guides, the farming year and reminders. */
class GuideController extends Controller
{
    public function __construct(private FeedPlan $plans, private CurrentFarm $current) {}

    private function type(string $type): string
    {
        abort_unless(FeedPlan::has($type), 404);

        return $type;
    }

    private function choices(): array
    {
        return array_intersect_key(config('enterprises.types'), config('feeding.guides'));
    }

    private function cycleFor(Request $request, string $type): ?Cycle
    {
        $id = $request->integer('cycle');

        return $id ? Cycle::where('enterprise', $type)->findOrFail($id) : null;
    }

    public function publicFeeding(Request $request, ?string $type = null)
    {
        return view('site.feeding', ['choices' => $this->choices(), 'type' => $type, 'plan' => $type ? $this->plans->make($this->type($type), $request->validate(FeedPlan::rules())) : null]);
    }

    public function feeding(Request $request, ?string $type = null)
    {
        $cycle = $type ? $this->cycleFor($request, $this->type($type)) : null;
        // Blank boxes mean "use the usual figure".
        $input = array_filter($request->validate(FeedPlan::rules()), fn ($v) => $v !== null);

        return view('admin.feeding', [
            'choices' => $this->choices(), 'type' => $type, 'cycle' => $cycle, 'farm' => $this->current->farm,
            'running' => $type ? Cycle::where('status', 'active')->where('enterprise', $type)->get() : collect(),
            'plan' => $type ? $this->plans->make($type, $input + ($cycle && ! $input ? FeedPlan::forCycle($cycle) : [])) : null,
        ]);
    }

    public function apiFeeding(Request $request, string $type)
    {
        $cycle = $this->cycleFor($request, $this->type($type));
        $input = array_filter($request->validate(FeedPlan::rules()), fn ($v) => $v !== null);

        // Sources are web addresses, and the app never sends people to other sites.
        return collect($this->plans->make($type, $input + ($cycle && ! $input ? FeedPlan::forCycle($cycle) : [])))->except('sources')->all();
    }

    public function saveFeeding(Request $request, string $type)
    {
        $request->validate(['cycle' => 'required|integer']);
        $cycle = $this->cycleFor($request, $this->type($type));
        $input = array_filter($request->validate(FeedPlan::rules()), fn ($v) => $v !== null);
        $input = $input ?: FeedPlan::forCycle($cycle);
        $this->plans->apply($cycle, $this->plans->make($type, $input), $input);

        return $request->is('api/*') ? ['ok' => true] : redirect("/admin/cycles/{$cycle->id}")->with('ok', 'Feeding plan saved. The feeding times are now in your reminders.');
    }

    // ---- The farming year -----------------------------------------------------
    private function mine(): array
    {
        return Cycle::where('status', 'active')->distinct()->pluck('enterprise')->all();
    }

    public function publicSeason(?int $month = null)
    {
        return view('site.season', ['m' => Season::month($month ?? today()->month)]);
    }

    public function season(Request $request, ?int $month = null)
    {
        $mine = $request->boolean('all') ? [] : $this->mine();

        return view('admin.season', ['m' => Season::month($month ?? today()->month, $mine), 'mine' => (bool) $mine]);
    }

    public function addSeasonTasks(int $month)
    {
        $n = Season::addTasks($month, $this->mine());

        return back()->with('ok', $n ? "{$n} jobs added to your tasks." : 'These jobs are already on your list.');
    }

    public function tick(int $id)
    {
        Reminder::findOrFail($id)->tick(today()->toDateString());

        return back();
    }
}
