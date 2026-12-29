<?php

namespace App\Services;

use App\Models\Cycle;
use App\Models\Diagnosis;
use App\Models\ProgrammeItem;
use App\Models\Task;
use App\Models\Treatment;
use App\Support\Access;
use App\Support\Growth;
use App\Support\Medicine;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The treatment programme: writes the recommended one for each batch, keeps exactly one open
 * task for each line, and turns a ticked task into a treatment record with its waiting time.
 */
class Programme
{
    /** Medicine => the age in days after which a missed one no longer helps, so we do not ask about it. */
    private const TOO_LATE = ['vitamins' => 14, 'nd-ib' => 28, 'gumboro' => 70, 'layer-killed' => 133, 'lime' => 0, 'pond-lime' => 0, 'inoculant' => 0, 'basal' => 14, 'gypsum' => 60];

    /** Enterprises counted in days of age. The others live for years, so their work follows the calendar. */
    public static function byAge(string $enterprise): bool
    {
        $t = config("enterprises.types.{$enterprise}");

        return (bool) ($t['days'] ?? null) || $enterprise === 'strawberry';
    }

    /** Makes sure every running batch has its programme, also those that started before programmes existed. */
    public function ready(): void
    {
        foreach (Cycle::where('status', 'active')->whereNull('programme_at')->get() as $c) {
            $this->build($c);
        }
    }

    /** For the daily run: people who only use the phone, or who have not opened Today, get their lists too. */
    public function readyAll(): void
    {
        $at = app(\App\Support\CurrentFarm::class);
        [$farm, $role] = [$at->farm, $at->role];
        try {
            foreach (Cycle::withoutGlobalScope('farm')->where('status', 'active')->whereNull('programme_at')->distinct()->pluck('farm_id') as $id) {
                $at->set(\App\Models\Farm::findOrFail($id), 'none');
                $this->ready();
            }
        } finally {
            $at->set($farm, $role);
        }
    }

    public function build(Cycle $c): void
    {
        app(Access::class)->without(fn () => DB::transaction(function () use ($c) {
            // Two pages opened together must not write it twice.
            if (! Cycle::whereKey($c->id)->whereNull('programme_at')->update(['programme_at' => now()])) {
                return;
            }
            $c->programme_at = now();
            $lines = collect(config("health.{$c->enterprise}", []))->map(fn ($line) => $this->plan($c, $line));
            $age = $c->age();
            // Ask only what still matters: not what is too late, and one question for each vaccine.
            $asked = $lines->where('state', 'past')->reject(fn ($l) => $age > (self::TOO_LATE[$l['uses'][0] ?? ''] ?? PHP_INT_MAX))->keyBy(fn ($l) => $l['uses'][0] ?? $l['key'])->pluck('key')->all();
            foreach ($lines as $l) {
                if ($l['state'] !== 'past' || in_array($l['key'], $asked, true)) {
                    $this->open(ProgrammeItem::create(['cycle_id' => $c->id] + $l));
                }
            }
        }));
    }

    /** One line of the catalogue, dated for this batch. */
    private function plan(Cycle $c, array $line): array
    {
        [$key, $title, $uses, $when, $mode, $why, $more] = $line;
        $aged = self::byAge($c->enterprise);
        $born = $aged ? $c->bornOn() : $c->started_on->copy();
        $starts = $born->copy()->addDays($when['day'] ?? 0);
        $until = isset($when['until']) ? $born->copy()->addDays($when['until']) : null;
        if (($c->definition()['engine'] ?? '') === 'crop' && ! $until && ! empty($when['every']) && $c->expected_end_on) {
            // The last routine spray leaves its waiting time before the first harvest.
            $until = $c->expected_end_on->copy()->subDays(max(3, $mode === 'do' ? (Medicine::dose($uses[0] ?? '', $c->enterprise)['wait'] ?? 0) : 0));
        }
        $state = isset($more['off']) ? 'off' : 'on';
        $once = empty($when['every']) && empty($when['month']);
        if ($starts->lt(today()) && ! $once) {
            $starts = today();
        } elseif ($once && $starts->lt(today()->subDays(3)) && $state === 'on') {
            $state = 'past';
        }
        if (empty($when['every']) && ! empty($when['month'])) {
            $starts = ProgrammeItem::inSeason($starts->max(today()), $when['month']);
            // Animals that miss this year's vaccine are not safe until next year, so we ask.
            if ($state === 'on' && ! $aged && $starts->gt(today()->addDays(60)) && (Medicine::find($uses[0] ?? null)['kind'] ?? '') === 'vaccine') {
                $state = 'past';
                for ($starts = today()->startOfMonth(); ! in_array($starts->month, $when['month']); $starts = $starts->copy()->subMonthNoOverflow());
            }
        }

        return ['key' => $key, 'title' => $title, 'uses' => $uses, 'mode' => $mode, 'state' => $state, 'why' => $why, 'how' => $more['how'] ?? null,
            'starts_on' => $starts, 'every' => isset($when['every']) ? (string) $when['every'] : null, 'until' => $until, 'months' => $when['month'] ?? null];
    }

    /** Heads, usual weight, water and hectares: what doses are worked out from. */
    public static function size(Cycle $c): array
    {
        return ['heads' => $c->alive(), 'kg' => Growth::weight($c), 'hectares' => (float) $c->hectares, 'water' => Growth::at($c->enterprise, 'water', $c->age())];
    }

    public function instructions(ProgrammeItem $i): string
    {
        $c = $i->cycle;
        $size = self::size($c);
        $m = $i->medicine();
        $lines = [$i->done_count === 1 && ! $i->every && $i->booster() ? 'This is the second dose. Without it the first one does not last.' : null, $i->how];
        if ($i->mode === 'check') {
            $first = $i->uses[0] ?? null;
            $lines[] = $first ? 'If you find it: '.Medicine::sentence($first, $c->enterprise, $size) : null;
        } else {
            $lines[] = $i->product || $i->dose
                ? trim(($i->product ?: $m['name'] ?? '').($i->dose ? ': '.$i->dose : ''), ': ').'.'
                : ($m ? Medicine::sentence($i->uses[0], $c->enterprise, $size) : null);
            $lines[] = $i->how ? null : ($m['how'] ?? null);
        }
        $lines[] = $m['care'] ?? null;
        $lines[] = ($i->mode === 'vet' || ($m['vet'] ?? false) && $i->mode !== 'check') ? 'Needs a vet.' : null;

        return implode("\n", array_filter($lines));
    }

    /** Keeps one open task for a line that is on, on the right day. */
    public function open(ProgrammeItem $i): ?Task
    {
        return app(Access::class)->without(function () use ($i) {
            $task = Task::where('programme_item_id', $i->id)->whereNull('completed_at')->first();
            $due = $i->state === 'on' && $i->cycle?->status === 'active' ? $i->next() : null;
            if (! $due) {
                $task?->delete();

                return null;
            }
            $data = ['title' => $i->title, 'instructions' => $this->instructions($i), 'due_on' => $due, 'priority' => in_array($i->kind(), ['vaccine', 'dip'], true) ? 'high' : 'normal'];
            if ($task) {
                $task->update($data);

                return $task;
            }

            return Task::create($data + ['cycle_id' => $i->cycle_id, 'programme_item_id' => $i->id]);
        });
    }

    /**
     * Ticks a task. For a line of the programme it also writes the treatment and opens the next one.
     *
     * @param  array{outcome?: string|null, use?: string|null, product?: string|null, dose?: string|null, wait?: int|null, milk?: int|null, date?: string|null, by?: string|null}  $d
     */
    public function complete(Task $task, array $d = []): ?Treatment
    {
        return app(Access::class)->without(fn () => DB::transaction(function () use ($task, $d) {
            $task = Task::lockForUpdate()->findOrFail($task->id);
            if ($task->completed_at) {
                return null;
            }
            $item = $task->item;
            // Looking and finding nothing is a job well done. One tap means exactly that.
            $outcome = $d['outcome'] ?? ($item?->mode === 'check' ? 'clear' : 'done');
            $date = Carbon::parse($d['date'] ?? today())->startOfDay()->min(today());
            $treatment = $outcome === 'done' && $item ? $this->record($item, $task, $d, $date) : null;
            $task->update(['completed_at' => now(), 'completed_by' => auth()->id(), 'outcome' => $outcome]);
            if ($item) {
                $item->update(['done_count' => $item->done_count + ($outcome === 'skipped' && ! $item->done_count && $item->booster() ? 2 : 1), 'last_on' => $date]);
                $this->open($item);
            }

            return $treatment;
        }));
    }

    private function record(ProgrammeItem $i, Task $task, array $d, Carbon $date): ?Treatment
    {
        $use = $d['use'] ?? $i->uses[0] ?? null;
        $m = Medicine::find($use);
        if (! $m && empty($d['product']) && ! $i->product) {
            return null; // a job without a product
        }
        $e = $i->cycle->enterprise;
        $w = $m ? Medicine::work($use, $e, self::size($i->cycle)) : null;
        $kind = $m['kind'] ?? 'medicine';

        return Treatment::create([
            'cycle_id' => $i->cycle_id, 'task_id' => $task->id, 'date' => $date, 'kind' => $kind,
            'product' => ($d['product'] ?? null) ?: ($i->product ?: $m['name']), 'active_ingredient' => $m['active'] ?? null, 'mode_of_action_group' => $m['group'] ?? null,
            'dose' => \Illuminate\Support\Str::limit(($d['dose'] ?? null) ?: ($i->dose ?: ($w['rate'] ?? '')), 250) ?: null, 'reason' => $i->title,
            'withdrawal_days' => $d['wait'] ?? $i->wait_days ?? (($w['meat'] ?? 0) + max(0, ($w['days'] ?? 1) - 1)),
            'milk_egg_withdrawal_days' => $d['milk'] ?? $i->milk_egg_wait_days ?? (isset($w) ? $this->milkWait($w) : 0),
            'administered_by' => ($d['by'] ?? null) ?: auth()->user()?->name,
        ]);
    }

    /** "Never for milk or eggs" becomes at least the meat wait, so a sale is stopped and the farmer has to think. */
    private function milkWait(array $w): int
    {
        return ($w['milk'] ?? max(28, $w['meat'])) + max(0, $w['days'] - 1);
    }

    /** Takes back a tick that was a mistake, with the treatment it wrote. */
    public function undo(Task $task): void
    {
        DB::transaction(function () use ($task) {
            $item = $task->item;
            if ($item && Task::where('programme_item_id', $item->id)->where('id', '>', $task->id)->whereNotNull('completed_at')->exists()) {
                throw ValidationException::withMessages(['task' => 'A later one is already done, so this one stays as it is.']);
            }
            Treatment::where('task_id', $task->id)->delete();
            if ($item) {
                Task::where('programme_item_id', $item->id)->whereNull('completed_at')->delete();
                $before = Task::where('programme_item_id', $item->id)->whereNotNull('completed_at')->where('id', '!=', $task->id)->latest('id')->first();
                $item->update(['done_count' => max(0, $item->done_count - 1), 'last_on' => $before?->completed_at->toDateString()]);
            }
            $task->update(['completed_at' => null, 'completed_by' => null, 'outcome' => null]);
        });
    }

    /** For a line that was due before the batch joined us. */
    public function past(ProgrammeItem $i, bool $done): void
    {
        $i->update($done ? ['state' => 'on', 'done_count' => $i->booster() ? 2 : 1, 'last_on' => $i->starts_on] : ['state' => 'on', 'starts_on' => today()]);
        $this->open($i);
    }

    /** What there is to do up to a day, across all running batches, in date order. */
    public function calendar(int $days, ?int $cycle = null): Collection
    {
        $to = today()->addDays($days);
        $open = Task::whereNotNull('programme_item_id')->whereNull('completed_at')->pluck('due_on', 'programme_item_id');

        return $this->items($cycle)->where('state', 'on')->flatMap(fn ($i) => array_map(fn ($d) => ['date' => $d, 'item' => $i], $i->dates($to, $open[$i->id] ?? null)))->sortBy(fn ($x) => $x['date']->toDateString())->values();
    }

    public function items(?int $cycle = null): Collection
    {
        return ProgrammeItem::with('cycle')->whereHas('cycle', fn ($q) => $q->where('status', 'active')->when($cycle, fn ($q) => $q->whereKey($cycle)))->orderBy('starts_on')->orderBy('id')->get();
    }

    /** What to have in the cupboard for the next weeks. Things for "look first" jobs are listed apart. */
    public function shopping(int $days = 30, ?int $cycle = null): array
    {
        $need = [];
        foreach ($this->calendar($days, $cycle) as ['item' => $i]) {
            $key = $i->uses[0] ?? null;
            if (! $key || $i->product) {
                continue;
            }
            $need[$i->mode === 'check' ? 'maybe' : 'buy'][$key][] = $i;
        }
        $sizes = [];
        $out = ['buy' => [], 'maybe' => []];
        foreach ($need as $list => $keys) {
            foreach ($keys as $key => $items) {
                $sum = [];
                foreach ($list === 'maybe' ? array_slice($items, 0, 1) : $items as $i) {
                    $b = Medicine::work($key, $i->cycle->enterprise, $sizes[$i->cycle_id] ??= self::size($i->cycle))['buy'] ?? null;
                    if ($b) {
                        $sum[$b[1]] = ($sum[$b[1]] ?? 0) + $b[0];
                    }
                }
                $out[$list][$key] = ['name' => Medicine::find($key)['name'], 'active' => Medicine::find($key)['active'], 'vet' => Medicine::find($key)['vet'], 'amount' => $sum ? implode(' and ', array_map(fn ($v, $u) => Medicine::amount($v, $u), $sum, array_keys($sum))) : null, 'for' => collect($items)->pluck('cycle.name')->unique()->implode(', ')];
            }
        }
        $out['maybe'] = array_diff_key($out['maybe'], $out['buy']);

        return $out;
    }

    /** The programme for something the farmer has chosen but not started. */
    public function preview(string $enterprise): Collection
    {
        $c = new Cycle(['enterprise' => $enterprise, 'started_on' => today(), 'start_age' => 0, 'quantity' => 0, 'status' => 'active']);
        $aged = self::byAge($enterprise);

        return collect(config("health.{$enterprise}", []))->map(function ($line) use ($c, $aged) {
            $i = new ProgrammeItem($this->plan($c, $line));

            return ['title' => $i->title, 'why' => $i->why, 'mode' => $i->mode, 'kind' => $i->kind(), 'off' => $line[6]['off'] ?? null, 'uses' => $line[2],
                'when' => $aged && empty($line[3]['month']) ? (($d = $line[3]['day'] ?? 0) < 0 ? abs($d).' days before' : ($d < 21 || $d % 7 ? "Day {$d}" : 'Week '.($d / 7))).($i->every ? ', then '.lcfirst(explode(', until', $i->rhythm())[0]) : '') : $i->rhythm()];
        });
    }

    /**
     * How well the programme is followed: jobs done in time out of all that were due.
     *
     * @return array{percent: int|null, done: int, due: int, late: int, streak: int}
     */
    public function score(int $days = 30): array
    {
        $rows = Task::whereDate('due_on', '>=', today()->subDays($days))->whereDate('due_on', '<=', today())->where(fn ($q) => $q->whereNull('outcome')->orWhere('outcome', '!=', 'before'))->get();
        // A job that is due today is not missed until tomorrow.
        $counted = $rows->reject(fn ($t) => ! $t->completed_at && $t->due_on->isToday());
        $ok = $counted->filter(fn ($t) => $t->completed_at && $t->completed_at->copy()->startOfDay()->lte($t->due_on->copy()->addDays(2)));
        $late = $rows->filter(fn ($t) => ! $t->completed_at && $t->due_on->lt(today()))->count();
        $records = \App\Models\DailyRecord::whereDate('date', '>=', today()->subDays(60))->pluck('date')->map(fn ($d) => $d->toDateString())->unique()->flip();
        $streak = 0;
        for ($d = isset($records[today()->toDateString()]) ? today() : today()->subDay(); isset($records[$d->toDateString()]); $d = $d->copy()->subDay()) {
            $streak++;
        }

        return ['percent' => $counted->count() ? (int) round($ok->count() / $counted->count() * 100) : null, 'done' => $ok->count(), 'due' => $counted->count(), 'late' => $late, 'streak' => $streak];
    }

    /** Starts a treatment the Doctor suggested: today's dose, a task for each further day, and the waiting time. */
    public function treat(Diagnosis $d, string $key, string $enterprise, ?float $kg, int $heads): Treatment
    {
        $m = Medicine::find($key);
        $w = Medicine::work($key, $enterprise, ['heads' => $heads, 'kg' => $kg, 'hectares' => (float) $d->cycle?->hectares]);
        if (! $w) {
            throw ValidationException::withMessages(['medicine' => 'This one is not for '.strtolower(config("enterprises.types.{$enterprise}.name")).'.']);
        }

        return app(Access::class)->without(fn () => DB::transaction(function () use ($d, $m, $w, $key, $enterprise, $heads, $kg) {
            $says = Medicine::sentence($key, $enterprise, ['heads' => $heads, 'kg' => $kg]);
            for ($n = 1; $n < min(10, $w['days']); $n++) {
                Task::create(['cycle_id' => $d->cycle_id, 'diagnosis_id' => $d->id, 'title' => "Day ".($n + 1)." of {$w['days']}: {$m['name']}", 'instructions' => $says."\n".$m['how'], 'due_on' => today()->addDays($n), 'priority' => 'high']);
            }

            return Treatment::create(['cycle_id' => $d->cycle_id, 'animal_id' => $d->animal_id, 'diagnosis_id' => $d->id, 'date' => today(), 'kind' => $m['kind'], 'product' => $m['name'], 'active_ingredient' => $m['active'], 'mode_of_action_group' => $m['group'],
                'dose' => \Illuminate\Support\Str::limit($w['rate'], 250), 'reason' => \Illuminate\Support\Str::limit($d->result['diagnosis'] ?? 'Doctor scan', 250), 'withdrawal_days' => $w['meat'] + max(0, $w['days'] - 1), 'milk_egg_withdrawal_days' => $this->milkWait($w), 'administered_by' => auth()->user()?->name]);
        }));
    }
}
