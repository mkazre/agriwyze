<?php

namespace App\Http\Controllers;

use App\Models\Cycle;
use App\Models\Diagnosis;
use App\Models\ProgrammeItem;
use App\Models\Task;
use App\Models\Treatment;
use App\Services\Programme;
use App\Support\CurrentFarm;
use App\Support\Growth;
use App\Support\Medicine;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Treatments and sprays: the recommended programme, ticking it off and changing it. */
class HealthController extends Controller
{
    public function __construct(private Programme $programme, private CurrentFarm $at) {}

    private function item(int $id): ProgrammeItem
    {
        return ProgrammeItem::with('cycle')->findOrFail($id);
    }

    public function index(Request $request)
    {
        $this->programme->ready();
        $cycle = $request->integer('cycle') ?: null;
        $items = $this->programme->items($cycle);
        $chosen = array_diff($this->at->farm->enterprises ?? [], Cycle::where('status', 'active')->pluck('enterprise')->all());

        if ($request->is('api/*')) {
            $dates = Task::whereNotNull('programme_item_id')->whereNull('completed_at')->pluck('due_on', 'programme_item_id');

            return ['score' => $this->programme->score(), 'shopping' => array_map('array_values', $this->programme->shopping(30, $cycle)), 'plans' => [],
                'items' => $items->whereIn('state', ['on', 'past'])->map(fn ($i) => $i->only('id', 'cycle_id', 'title', 'why', 'mode', 'state') + ['cycle' => $i->cycle->name, 'rhythm' => $i->rhythm(), 'next' => isset($dates[$i->id]) ? $dates[$i->id]->toDateString() : null, 'how' => $this->programme->instructions($i)])->values()];
        }

        return view('admin.health', [
            'cycles' => Cycle::where('status', 'active')->orderBy('name')->get(), 'cycle' => $cycle, 'items' => $items->groupBy('cycle_id'),
            'due' => Task::with('item.cycle')->whereNotNull('programme_item_id')->whereNull('completed_at')->whereDate('due_on', '<=', today()->addDays(7))->when($cycle, fn ($q) => $q->where('cycle_id', $cycle))->orderBy('due_on')->get(),
            'dates' => Task::whereNotNull('programme_item_id')->whereNull('completed_at')->pluck('due_on', 'programme_item_id'),
            'calendar' => $this->programme->calendar(90, $cycle)->filter(fn ($x) => $x['date']->gt(today()->addDays(7)))->groupBy(fn ($x) => $x['date']->format('F Y')),
            'shopping' => $this->programme->shopping(30, $cycle), 'score' => $this->programme->score(),
            'plans' => collect($cycle ? [] : $chosen)->filter(fn ($e) => config("health.{$e}"))->mapWithKeys(fn ($e) => [$e => $this->programme->preview($e)]),
            'given' => Treatment::with(['cycle', 'animal'])->when($cycle, fn ($q) => $q->where('cycle_id', $cycle))->latest('date')->latest('id')->take(8)->get(),
        ]);
    }

    /** One line: how to give it, how much, and the form to change it. */
    public function show(int $id)
    {
        $i = $this->item($id);
        $size = Programme::size($i->cycle);

        return view('admin.health-item', ['i' => $i, 'size' => $size, 'task' => Task::where('programme_item_id', $id)->whereNull('completed_at')->first(), 'done' => Task::where('programme_item_id', $id)->whereNotNull('completed_at')->latest('completed_at')->take(12)->get(),
            'work' => collect($i->uses)->mapWithKeys(fn ($k) => [$k => Medicine::work($k, $i->cycle->enterprise, $size)])->filter(), 'all' => Medicine::forEnterprise($i->cycle->enterprise)]);
    }

    public function save(Request $request, int $id)
    {
        $i = $this->item($id);
        $d = $request->validate(['do' => 'nullable|in:on,off,past-done,past-now,reset', 'product' => 'nullable|string|max:255', 'dose' => 'nullable|string|max:255', 'next_on' => 'nullable|date|after_or_equal:today', 'every' => ['nullable', 'regex:/^\d{1,3}(,\d{1,3}){0,4}$/'], 'wait_days' => 'nullable|integer|between:0,365', 'milk_egg_wait_days' => 'nullable|integer|between:0,365', 'use' => ['nullable', Rule::in(array_keys(config('medicines')))]]);
        $do = $d['do'] ?? null;
        if (str_starts_with((string) $do, 'past-')) {
            $this->programme->past($i, $do === 'past-done');
            if ($request->is('api/*')) {
                return ['message' => $do === 'past-done' ? 'Marked as done before you joined.' : 'Added to today\'s jobs.'];
            }

            return back()->with('ok', $do === 'past-done' ? 'Good. We marked it as done before you joined.' : 'Added to today\'s jobs.');
        }
        if ($do === 'on' || $do === 'off') {
            $i->update(['state' => $do] + ($do === 'on' && $i->starts_on->lt(today()) && ! $i->done_count ? ['starts_on' => today()] : []));
            $this->programme->open($i);
            if ($request->is('api/*')) {
                return ['message' => $do === 'on' ? 'Switched on.' : 'Switched off.'];
            }

            return back()->with('ok', $do === 'on' ? 'Switched on. It is on your list again.' : 'Switched off. We will not remind you of it.');
        }
        if ($do === 'reset') {
            $i->update(['product' => null, 'dose' => null, 'wait_days' => null, 'milk_egg_wait_days' => null]);
        } else {
            $i->fill(collect($d)->only('product', 'dose', 'wait_days', 'milk_egg_wait_days')->all());
            if (! empty($d['use']) && Medicine::dose($d['use'], $i->cycle->enterprise)) {
                $i->uses = array_values(array_unique([$d['use'], ...$i->uses]));
            }
            if (array_key_exists('every', $d) && $i->every) {
                $i->every = $d['every'] ?: $i->every;
            }
            $i->save();
        }
        $task = $this->programme->open($i);
        if ($task && ! empty($d['next_on'])) {
            $task->update(['due_on' => $d['next_on']]);
        }

        return redirect("/admin/health/{$id}")->with('ok', $do === 'reset' ? 'Back to our recommendation.' : 'Saved. Your reminders use the new details.');
    }

    /** The phone only answers and switches. Changing a dose needs the whole page. */
    public function answer(Request $request, int $id)
    {
        $request->validate(['do' => 'required|in:on,off,past-done,past-now']);

        return $this->save($request, $id);
    }

    /** A line of the farmer's own. */
    public function add(Request $request)
    {
        if ($request->input('do') === 'past-all') {
            $this->programme->items($request->integer('cycle') ?: null)->where('state', 'past')->each(fn ($i) => $this->programme->past($i, true));

            return back()->with('ok', 'Good. All marked as done before you joined.');
        }
        $d = $request->validate(['cycle_id' => ['required', CurrentFarm::owns(Cycle::class)], 'title' => 'required|string|max:160', 'use' => ['nullable', Rule::in(array_keys(config('medicines')))], 'product' => 'nullable|string|max:255', 'dose' => 'nullable|string|max:255', 'starts_on' => 'required|date|after_or_equal:today', 'every' => 'nullable|integer|between:1,365', 'wait_days' => 'nullable|integer|between:0,365', 'milk_egg_wait_days' => 'nullable|integer|between:0,365']);
        $i = ProgrammeItem::create(collect($d)->except('use')->all() + ['uses' => array_values(array_filter([$d['use'] ?? null])), 'mode' => 'do']);
        $this->programme->open($i);

        return redirect('/admin/health?cycle='.$i->cycle_id)->with('ok', 'Added to your programme.');
    }

    public static function doneRules(): array
    {
        return ['outcome' => 'nullable|in:done,clear,skipped', 'use' => ['nullable', Rule::in(array_keys(config('medicines')))], 'product' => 'nullable|string|max:255', 'dose' => 'nullable|string|max:255', 'wait' => 'nullable|integer|between:0,365', 'milk' => 'nullable|integer|between:0,365', 'date' => 'nullable|date|before_or_equal:today', 'by' => 'nullable|string|max:120'];
    }

    public function done(Request $request, int $id)
    {
        $task = Task::with('item')->findOrFail($id);
        if ($task->completed_at) {
            $this->programme->undo($task);

            return back()->with('ok', 'Taken back.');
        }
        $d = $request->validate(self::doneRules());
        $t = $this->programme->complete($task, $d);
        $clear = $t ? $t->date->copy()->addDays($t->withdrawal_days) : null;

        return back()->with('ok', match (true) {
            $clear && $clear->isFuture() => "Done and recorded. Wait until {$clear->format('j M Y')} before slaughter or harvest.",
            $t !== null => 'Done and recorded.',
            ($d['outcome'] ?? null) === 'skipped' => 'Skipped. The next one is on your list.',
            default => 'Done. Well kept up.',
        });
    }

    /** Uses one of the Doctor's suggestions, with our dose. */
    public function treat(Request $request, int $id)
    {
        abort_unless($this->at->allows('doctor'), 403);
        $scan = Diagnosis::where('status', 'done')->findOrFail($id);
        $d = $request->validate(['medicine' => ['required', Rule::in(array_keys(config('medicines')))], 'heads' => 'nullable|integer|between:1,10000000', 'kg' => 'nullable|numeric|between:0.01,1500']);
        abort_unless($scan->cycle_id || $scan->animal_id, 422, 'Link the scan to a batch or an animal first.');
        $e = \App\Services\Doctor::enterprise($scan) ?? abort(422);
        $this->programme->treat($scan, $d['medicine'], $e, isset($d['kg']) ? (float) $d['kg'] : ($scan->cycle ? Growth::weight($scan->cycle) : null), (int) ($d['heads'] ?? 1));

        if ($request->is('api/*')) {
            return ['message' => 'Recorded for today. The next days are on your job list, and we watch the waiting time.'];
        }

        return back()->with('ok', 'Recorded for today. The next days are on your task list, and we watch the waiting time.');
    }
}
