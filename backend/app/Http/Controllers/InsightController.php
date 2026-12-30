<?php

namespace App\Http\Controllers;

use App\Models\InsightReport;
use App\Models\Task;
use App\Services\Insights;
use App\Services\InsightReporter;
use App\Services\Programme;
use App\Support\Access;
use App\Support\CurrentFarm;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

/** Insights from the farm's records, and the reports Agriwyze AI writes about them. */
class InsightController extends Controller
{
    public function __construct(private Insights $insights, private CurrentFarm $at) {}

    /** Reports written with money in them stay with people who may see money. */
    private function reports()
    {
        return InsightReport::query()->when(! $this->at->allows('finance'), fn ($q) => $q->where('user_id', auth()->id()));
    }

    public function index(Request $request, Programme $programme)
    {
        $programme->ready();
        $all = $this->insights->all($this->at->allows('finance'));
        $theme = array_key_exists((string) $request->query('theme'), Insights::THEMES) ? $request->query('theme') : null;
        if ($request->is('api/*')) {
            return ['themes' => Insights::THEMES, 'insights' => $all, 'score' => $programme->score(), 'reports' => $this->reports()->latest('id')->take(10)->get()->map(fn ($r) => $r->only('id', 'theme', 'body') + ['date' => $r->created_at->format('j M Y')])];
        }

        return view('admin.insights', ['all' => collect($all), 'theme' => $theme, 'score' => $programme->score(), 'reports' => $this->reports()->latest('id')->take(12)->get()]);
    }

    public function show(int $id)
    {
        return view('admin.insight-report', ['r' => $this->reports()->findOrFail($id)]);
    }

    public function write(Request $request, InsightReporter $writer)
    {
        $theme = $request->validate(['theme' => ['required', Rule::in(['all', ...array_keys(Insights::THEMES)])]])['theme'];
        abort_if($theme === 'weather' && ! (app(Access::class)->has('weather') && app(Access::class)->has('weather.ai')), 403, 'Weather is not in your package.');
        abort_if($theme === 'money' && ! $this->at->allows('finance'), 403, 'Your role does not include money.');
        app(Access::class)->need('insight_reports');
        set_time_limit(300);
        try {
            $body = $writer->write($theme, $this->at->allows('finance'));
        } catch (RuntimeException $e) {
            return $request->is('api/*') ? response()->json(['message' => $e->getMessage(), 'ticket' => true], 503) : back()->withErrors(['theme' => $e->getMessage()]);
        }
        $r = InsightReport::create(['user_id' => auth()->id(), 'theme' => $theme, 'body' => $body]);

        return $request->is('api/*') ? response()->json($r->only('id', 'theme', 'body') + ['date' => $r->created_at->format('j M Y')], 201) : redirect("/admin/insights/{$r->id}");
    }

    /** Puts the report's four-week plan on the task list. */
    public function plan(int $id)
    {
        $r = $this->reports()->findOrFail($id);
        $n = 0;
        foreach ($r->body['days'] ?? [] as $d) {
            $due = rescue(fn () => \Illuminate\Support\Carbon::createFromFormat('!Y-m-d', $d['date']), today(), false)->max(today())->min($r->created_at->copy()->addDays(12)->max(today()));
            $n += Task::firstOrCreate(['title' => \Illuminate\Support\Str::limit($d['job'], 200)], ['instructions' => $d['why'], 'due_on' => $due])->wasRecentlyCreated ? 1 : 0;
        }
        foreach ($r->body['plan'] ?? [] as $w) {
            $due = $r->created_at->copy()->startOfDay()->addWeeks(max(0, min(8, (int) $w['week'] - 1)))->addDays(2)->max(today());
            foreach ($w['jobs'] as $j) {
                $n += Task::firstOrCreate(['title' => \Illuminate\Support\Str::limit($j, 200), 'instructions' => 'From your report of '.$r->created_at->format('j M Y').'.'], ['due_on' => $due])->wasRecentlyCreated ? 1 : 0;
            }
        }

        return back()->with('ok', $n ? "{$n} jobs added to your list." : 'These jobs are already on your list.');
    }
}
