<?php

namespace App\Services;

use App\Jobs\SendFarmMail;
use App\Models\Alert;
use App\Models\Cycle;
use App\Models\DailyRecord;
use App\Models\Farm;
use App\Models\Item;
use App\Models\Reminder;
use App\Models\Task;
use App\Models\User;
use App\Services\Weather\Advice;
use App\Services\Weather\Weather;
use App\Support\Access;
use App\Support\CurrentFarm;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The emails that guide a farm through its day: the plan each morning, a note at the time of each reminder,
 * what is still open in the evening, warnings at once, and a report each week.
 * Everything is worked out in the farm's own time, and for one person's role on one farm.
 */
class Updates
{
    /** kind => [name, what it is] */
    public const KINDS = [
        'daily' => ['Morning plan', 'Every morning: the jobs and times for today, the weather, and how yesterday went.'],
        'timed' => ['Reminders at their time', 'At the minute a reminder is due, such as feeding, watering or a treatment.'],
        'evening' => ['Evening check', 'Late in the afternoon, only when jobs of today are still open.'],
        'alerts' => ['Warnings', 'At once, when a device passes its limit or the Doctor finds something urgent.'],
        'weekly' => ['Weekly report', 'Every Monday: how each batch did, compared with the week before, and what comes next.'],
    ];

    public const EVENING = '17:30';

    /** Adding figures: field => [name, unit]. Deaths come first, because they need action. */
    private const SUMS = ['deaths' => ['Deaths', ''], 'eggs' => ['Eggs', ''], 'milk_l' => ['Milk', 'litres'], 'feed_kg' => ['Feed given', 'kg']];

    public function __construct(private CurrentFarm $at, private Access $access) {}

    // ---- When ---------------------------------------------------------------------

    /** Called every minute. Puts what is due in the line for sending, and gives how many. */
    public function due(): int
    {
        $n = 0;
        foreach (Farm::where('kind', 'farm')->whereNotNull('onboarded_at')->distinct()->pluck('timezone') as $zone) {
            $now = now($zone);
            $n += $this->plan('daily', $zone, $now, $now->copy()) + $this->plan('evening', $zone, $now, $now->copy(), self::EVENING);
            if ($now->isMonday()) {
                $n += $this->plan('weekly', $zone, $now, $now->copy()->subHour());
            }
            $n += $this->reminders($zone, $now);
        }

        return $n;
    }

    /** Everyone whose time has come within the last three hours: a short break of the server loses nothing. */
    private function plan(string $kind, string $zone, Carbon $now, Carbon $upTo, ?string $fixed = null): int
    {
        if (! $upTo->isSameDay($now)) {
            return 0;
        }
        $from = $upTo->copy()->subHours(3);
        [$from, $to] = [$from->isSameDay($now) ? $from->format('H:i') : '00:00', $upTo->format('H:i')];
        if ($fixed && ($fixed < $from || $fixed > $to)) {
            return 0;
        }
        $rows = $this->people($kind, $zone)->when(! $fixed, fn ($q) => $q->whereBetween('farm_user.mail_at', [$from, $to]))
            ->whereNotExists(fn ($q) => $q->from('farm_mails')->whereColumn('farm_mails.farm_id', 'farm_user.farm_id')->whereColumn('farm_mails.user_id', 'farm_user.user_id')->where('farm_mails.kind', $kind)->where('ref', $now->toDateString()))
            ->limit(500)->get(['farm_user.farm_id', 'farm_user.user_id']);

        return $rows->filter(fn ($r) => $this->once($r->farm_id, $r->user_id, $kind, $now->toDateString()))
            ->each(fn ($r) => SendFarmMail::dispatch($r->farm_id, $r->user_id, $kind))->count();
    }

    private function reminders(string $zone, Carbon $now): int
    {
        $from = $now->copy()->subMinutes(10);
        $day = $now->copy()->startOfDay()->shiftTimezone(config('app.timezone'));
        $due = Reminder::withoutGlobalScope('farm')->where('active', true)->whereBetween('time', [$from->isSameDay($now) ? $from->format('H:i') : '00:00', $now->format('H:i')])
            ->whereIn('farm_id', Farm::where('timezone', $zone)->where('kind', 'farm')->select('id'))
            ->where(fn ($q) => $q->whereNull('cycle_id')->orWhereIn('cycle_id', DB::table('cycles')->where('status', 'active')->select('id')))->get()
            ->filter(fn ($r) => $r->dueOn($day))->groupBy('farm_id');
        if ($due->isEmpty()) {
            return 0;
        }
        $n = 0;
        $done = DB::table('reminder_ticks')->whereIn('reminder_id', $due->flatten()->pluck('id'))->whereDate('date', $day)->pluck('reminder_id')->flip();
        foreach ($this->people('timed', $zone)->whereIn('farm_user.farm_id', $due->keys())->get(['farm_user.farm_id', 'farm_user.user_id', 'farm_user.mail_at', 'farm_user.mail_daily']) as $p) {
            $ids = $due[$p->farm_id]->reject(fn ($r) => isset($done[$r->id]))
                // The morning plan has only just said so.
                ->reject(fn ($r) => $p->mail_daily && $r->time >= $p->mail_at && $r->time <= Carbon::parse($p->mail_at)->addMinutes(20)->format('H:i'))
                ->filter(fn ($r) => $this->once($p->farm_id, $p->user_id, 'timed', $r->id.'|'.$now->toDateString()))->pluck('id')->values()->all();
            if ($ids) {
                SendFarmMail::dispatch($p->farm_id, $p->user_id, 'timed', $ids);
                $n++;
            }
        }

        return $n;
    }

    /** A new warning goes out at once, to everyone whose role covers it. */
    public static function alert(Alert $a): void
    {
        if (! in_array($a->level, ['critical', 'warning'], true)) {
            return;
        }
        foreach (DB::table('farm_user')->where('farm_id', $a->farm_id)->where('mail_alerts', true)->whereIn('user_id', User::whereNotNull('email_verified_at')->select('id'))->pluck('user_id') as $user) {
            SendFarmMail::dispatch($a->farm_id, $user, 'alerts', [$a->id])->afterCommit();
        }
    }

    private function people(string $kind, string $zone)
    {
        return DB::table('farm_user')->join('farms', 'farms.id', '=', 'farm_user.farm_id')->where('farms.kind', 'farm')->where('farms.timezone', $zone)->whereNotNull('farms.onboarded_at')->where("farm_user.mail_$kind", true)
            // Never to an address that nobody has confirmed: it may be a stranger's.
            ->whereIn('farm_user.user_id', User::whereNotNull('email_verified_at')->select('id'));
    }

    private function once(int $farm, int $user, string $kind, string $ref): bool
    {
        return DB::table('farm_mails')->insertOrIgnore(['farm_id' => $farm, 'user_id' => $user, 'kind' => $kind, 'ref' => $ref, 'created_at' => now()]) === 1;
    }

    // ---- What ---------------------------------------------------------------------

    /** Null when there is nothing worth an email, or when the package or the role does not include it. */
    public function make(Farm $farm, User $user, string $kind, array $ids = []): ?array
    {
        $role = DB::table('farm_user')->where(['farm_id' => $farm->id, 'user_id' => $user->id])->value('role');
        if (! $role) {
            return null;
        }

        return $this->inside($farm, $role, function () use ($kind, $ids) {
            if (in_array($this->access->state(), ['ended', 'suspended'], true) || ! $this->access->has("mail.$kind")) {
                return null;
            }

            return match ($kind) {
                'daily' => $this->morning(), 'timed' => $this->atTheTime($ids), 'evening' => $this->evening(), 'alerts' => $this->warning($ids), 'weekly' => $this->week(),
            };
        });
    }

    private function inside(Farm $farm, string $role, Closure $work): mixed
    {
        [$before, $was, $zone] = [$this->at->farm, $this->at->role, date_default_timezone_get()];
        $this->at->set($farm, $role);
        // "Today" is the farm's own day. Close to midnight that can be another date than the server's.
        if (now($farm->timezone)->toDateString() !== today()->toDateString()) {
            date_default_timezone_set($farm->timezone);
        }
        try {
            return $work();
        } finally {
            date_default_timezone_set($zone);
            $this->at->set($before, $was);
        }
    }

    private function sees(string $area): bool
    {
        return $this->at->allows($area);
    }

    /** Jobs without a time of day, the late ones first. */
    private function jobs(Carbon $upTo, ?Carbon $from = null): Collection
    {
        return $this->sees('production') && $this->access->has('m.tasks')
            ? Task::with('cycle')->whereNull('completed_at')->whereDate('due_on', '<=', $upTo)->when($from, fn ($q) => $q->whereDate('due_on', '>=', $from))->orderBy('due_on')->orderByRaw("priority = 'high' DESC")->take(40)->get() : collect();
    }

    private function job(Task $t, bool $day = false): array
    {
        $late = $t->due_on->lt(today());

        return ['at' => $day ? $t->due_on->format('D j M') : null, 'title' => $t->title, 'text' => self::brief(implode(' ', array_filter([$t->cycle ? $t->cycle->name.'.' : null, $t->instructions])), $day ? 130 : 260), 'tag' => $late ? 'Late since '.$t->due_on->format('j M') : ($t->priority === 'high' ? 'Important' : null), 'tone' => $late ? 'bad' : 'warn'];
    }

    /** Whole sentences only: half a dose is worse than none. */
    private static function brief(string $text, int $max): string
    {
        $text = trim((string) preg_replace('/\s+/', ' ', $text));
        if (mb_strlen($text) <= $max) {
            return $text;
        }
        $out = '';
        // A point inside a number, or after a short unit, does not end a sentence.
        foreach (preg_split('/(?<=[.!?])\s+(?=[A-Z0-9])/', $text) as $s) {
            if (mb_strlen($out.$s) > $max) {
                break;
            }
            $out .= $s.' ';
        }

        return trim($out.'Open your list for all the steps.');
    }

    private function timed(array $r): array
    {
        return ['at' => $r['time'], 'title' => $r['title'], 'text' => self::brief((string) $r['details'], 400)];
    }

    private function more(string $what, Collection $all, int $max, Closure $row): array
    {
        return array_filter(['type' => 'list', 'title' => $what, 'rows' => $all->take($max)->map($row)->values()->all(), 'more' => $all->count() > $max ? 'And '.($all->count() - $max).' more in your farm.' : null]);
    }

    private function today(): Collection
    {
        return $this->sees('production') && $this->access->has('m.reminders') ? Reminder::upcoming(1)->reject(fn ($r) => $r['done'])->values() : collect();
    }

    public function morning(): ?array
    {
        $production = $this->sees('production');
        if ($production) {
            // A farm nobody opened for days still gets its new jobs.
            app(Programme::class)->ready();
            app(Advice::class)->sync();
        }
        [$times, $jobs] = [$this->today(), $this->jobs(today())];
        $late = $jobs->filter(fn ($t) => $t->due_on->lt(today()));
        $now = $jobs->reject(fn ($t) => $t->due_on->lt(today()));
        $blocks = [];
        if ($production && $sky = $this->sky()) {
            $blocks[] = $sky;
        }
        if ($times->isNotEmpty()) {
            $blocks[] = $this->more('At these times today', $times, 14, fn ($r) => $this->timed($r));
        }
        if ($now->isNotEmpty()) {
            $blocks[] = $this->more('Jobs for today', $now, 10, fn ($t) => $this->job($t));
        }
        if ($late->isNotEmpty()) {
            $blocks[] = $this->more('Still waiting from before', $late, 5, fn ($t) => $this->job($t));
        }
        $yesterday = array_merge($production ? $this->sums(today()->subDay(), today()->subDay(), today()->subDays(8), today()->subDays(2), 7) : [], $this->money(today()->subDay(), today()->subDay()));
        if ($yesterday) {
            $blocks[] = ['type' => 'stats', 'title' => 'Yesterday on your farm', 'cells' => $yesterday, 'note' => $production ? 'Compared with your usual day in the week before.' : null];
        } elseif ($production && $this->access->has('records') && Cycle::where('status', 'active')->exists()) {
            $blocks[] = ['type' => 'note', 'title' => 'Yesterday has no records', 'text' => 'Write down feed, deaths, eggs or milk today. It takes a minute, and your advice becomes better with every record.'];
        }
        if ($low = $this->low()) {
            $blocks[] = $low;
        }
        if (! $blocks) {
            return null;
        }
        $n = $times->count() + $jobs->count();

        return ['subject' => ($n ? $n.' '.Str::plural('thing', $n).' to do today' : 'Your farm today').', '.today()->format('D j M'), 'title' => 'Good morning', 'lines' => [$n ? 'This is the plan for '.$this->at->farm->name.' on '.today()->format('l j F').'. Tick each job off as you finish it.' : 'There are no jobs for '.$this->at->farm->name.' on '.today()->format('l j F').'. This is how it stands.'], 'blocks' => $blocks, 'path' => '/admin', 'button' => 'Open today\'s list'];
    }

    public function atTheTime(array $ids): ?array
    {
        $rows = $this->today()->whereIn('id', $ids)->values();
        if ($rows->isEmpty()) {
            return null; // done in the meantime
        }
        $first = $rows[0];

        return ['subject' => "{$first['time']} {$first['title']}".($rows->count() > 1 ? ' and '.($rows->count() - 1).' more' : ''), 'title' => 'It is time', 'lines' => [], 'blocks' => [$this->more('Now, at '.$this->at->farm->name, $rows, 20, fn ($r) => $this->timed($r))], 'path' => '/admin', 'button' => 'Mark it done'];
    }

    public function evening(): ?array
    {
        $jobs = $this->jobs(today(), today());
        $times = $this->today()->filter(fn ($r) => $r['time'] < now($this->at->farm->timezone)->format('H:i'))->values();
        $n = $jobs->count() + $times->count();
        if (! $n) {
            return null;
        }
        $tomorrow = $this->jobs(today()->addDay(), today()->addDay());
        $blocks = [['type' => 'list', 'title' => 'Not ticked off yet', 'rows' => [...$times->take(10)->map(fn ($r) => $this->timed($r)), ...$jobs->take(10)->map(fn ($t) => $this->job($t))]]];
        if ($tomorrow->isNotEmpty()) {
            $blocks[] = $this->more('Tomorrow', $tomorrow, 5, fn ($t) => $this->job($t));
        }

        return ['subject' => $n.' '.Str::plural('job', $n).' still open today', 'title' => 'Before the day ends', 'lines' => ['If these are done, tick them off. If not, there is still some light left.'], 'blocks' => $blocks, 'path' => '/admin', 'button' => 'Open my list'];
    }

    public function warning(array $ids): ?array
    {
        $a = Alert::with('cycle')->whereNull('resolved_at')->find($ids[0] ?? 0);
        if (! $a || ! ($a->alert_rule_id ? $this->sees('devices') : $this->sees('production') || $this->sees('stock'))) {
            return null;
        }

        return ['subject' => ($a->level === 'critical' ? 'Act now: ' : 'Please check: ').$a->title, 'title' => $a->title, 'lines' => [], 'blocks' => [['type' => 'note', 'tone' => $a->level === 'critical' ? 'bad' : 'warn', 'title' => $a->level === 'critical' ? 'This needs you now' : 'Look at this today', 'text' => trim(($a->cycle ? $a->cycle->name.'. ' : '').$a->body)]], 'path' => $a->cycle_id ? "/admin/cycles/{$a->cycle_id}" : '/admin', 'button' => 'Open it'];
    }

    public function week(): ?array
    {
        [$from, $to] = [today()->subDays(7), today()->subDay()];
        [$production, $finance] = [$this->sees('production'), $this->sees('finance')];
        $cycles = $production ? Cycle::where('status', 'active')->latest('started_on')->take(8)->get() : collect();
        $cells = array_merge($production ? $this->sums($from, $to, $from->copy()->subDays(7), $from->copy()->subDay()) : [], $this->money($from, $to, $from->copy()->subDays(7), $from->copy()->subDay()));
        $score = $production ? app(Programme::class)->score(7) : ['due' => 0];
        if ($score['due'] ?? 0) {
            array_unshift($cells, ['label' => 'Jobs done on time', 'value' => "{$score['done']} of {$score['due']}", 'note' => $score['late'] ? $score['late'].' still open' : 'None left open', 'tone' => $score['late'] ? 'warn' : 'good']);
        }
        $blocks = $cells ? [['type' => 'stats', 'title' => 'The week in numbers', 'cells' => $cells, 'note' => 'Compared with the week before.']] : [];
        $rows = $cycles->map(function ($c) use ($finance) {
            $kpis = collect(app(CycleMetrics::class)->for($c)['kpis'])->reject(fn ($k) => $k['unit'] === 'money' && ! $finance);
            // The ones with a target say the most.
            $show = $kpis->sortBy(fn ($k) => ['critical' => 0, 'warning' => 1, 'good' => 2][$k['state']] ?? 3)->take(4);
            $worst = $kpis->pluck('state')->filter()->sortBy(fn ($s) => ['critical' => 0, 'warning' => 1, 'good' => 2][$s])->first();

            return ['title' => $c->name, 'text' => $show->map(fn ($k) => $k['label'].': '.kpi($k))->join(' · '), 'tag' => ['critical' => 'Act', 'warning' => 'Watch', 'good' => 'On target'][$worst] ?? null, 'tone' => ['critical' => 'bad', 'warning' => 'warn', 'good' => 'good'][$worst] ?? null];
        });
        if ($rows->isNotEmpty()) {
            $blocks[] = ['type' => 'list', 'title' => 'Each batch and block', 'rows' => $rows->all()];
        }
        if ($production && $this->access->has('insights') && $tips = array_slice(app(Insights::class)->all($finance), 0, 3)) {
            $blocks[] = ['type' => 'list', 'title' => 'What would help most', 'rows' => array_map(fn ($i) => ['title' => $i['title'], 'text' => trim($i['why'].' '.$i['do'])], $tips)];
        }
        $next = $this->jobs(today()->addDays(6), today());
        if ($next->isNotEmpty()) {
            $blocks[] = $this->more('Coming this week', $next, 8, fn ($t) => $this->job($t, true));
        }
        if (! $blocks) {
            return null;
        }

        return ['subject' => 'Your farm last week, '.$from->format('j M').' to '.$to->format('j M'), 'title' => 'Your weekly report', 'lines' => [$this->at->farm->name.', '.$from->format('j F').' to '.$to->format('j F').'.'], 'blocks' => $blocks, 'path' => $production && $this->access->has('insights') ? '/admin/insights' : '/admin', 'button' => 'See the full picture'];
    }

    private function sky(): ?array
    {
        if (! $this->access->has('weather')) {
            return null;
        }
        $day = app(Weather::class)->forecast()?->days[0] ?? null;
        $say = app(Advice::class)->headline();

        return $say ? ['type' => 'note', 'title' => 'Weather', 'text' => trim(($day && isset($day['max'], $day['min']) ? round($day['min']).' to '.round($day['max']).'°C. ' : '').$say)] : null;
    }

    private function low(): ?array
    {
        if (! $this->sees('stock') || ! $this->access->has('stock')) {
            return null;
        }
        $low = Item::where('reorder_level', '>', 0)->whereColumn('on_hand', '<=', 'reorder_level')->orderBy('name')->get();

        return $low->isEmpty() ? null : $this->more('Running low in the store room', $low, 5, fn ($i) => ['title' => $i->name, 'text' => rtrim(rtrim(number_format((float) $i->on_hand, 1), '0'), '.').' '.$i->unit.' left']);
    }

    /** What was recorded between two days, beside the period before it. $per turns that period into one usual day. */
    private function sums(Carbon $a, Carbon $b, Carbon $x, Carbon $y, int $per = 1): array
    {
        $pick = 'COUNT(*) AS n, '.implode(', ', array_map(fn ($f) => "COALESCE(SUM($f), 0) AS $f", array_keys(self::SUMS)));
        $of = fn ($from, $to) => DailyRecord::whereDate('date', '>=', $from)->whereDate('date', '<=', $to)->selectRaw($pick)->toBase()->first();
        [$now, $was] = [$of($a, $b), $of($x, $y)];
        if (! $now->n) {
            return [];
        }
        $out = [];
        foreach (self::SUMS as $f => [$name, $unit]) {
            [$v, $w] = [(float) $now->$f, (float) $was->$f / $per];
            if ($v || $w) {
                $out[] = ['label' => $name, 'value' => trim(number_format($v, $v == round($v) ? 0 : 1).' '.$unit)] + ($was->n ? $this->change($v, $w, $f === 'deaths' ? -1 : ($f === 'feed_kg' ? 0 : 1)) : []);
            }
        }

        return $out;
    }

    /** @param int $good 1 when more is better, -1 when less is better, 0 when it says nothing by itself */
    private function change(float $v, float $w, int $good): array
    {
        if ($w == 0.0) {
            return $v ? ['note' => 'None before', 'tone' => $good < 0 ? 'bad' : null] : [];
        }
        $p = round(($v - $w) / abs($w) * 100);
        $say = abs($p) < 3 ? 'About the same' : (abs($p) > 300 ? 'Much '.($p > 0 ? 'more' : 'less') : abs($p).'% '.($p > 0 ? 'more' : 'less'));

        return ['note' => $say, 'tone' => abs($p) < 3 || ! $good ? null : ($p * $good > 0 ? 'good' : 'bad')];
    }

    private function money(Carbon $a, Carbon $b, ?Carbon $x = null, ?Carbon $y = null): array
    {
        if (! $this->sees('finance')) {
            return [];
        }
        $of = fn ($from, $to) => app(Reports::class)->profitAndLoss($from->toDateString(), $to->toDateString());
        $now = $of($a, $b);
        if (! $now['total_income'] && ! $now['total_cost']) {
            return [];
        }
        $was = $x ? $of($x, $y) : null;
        $out = [];
        foreach (['total_income' => ['Income', 1], 'total_cost' => ['Costs', 0], 'net' => ['Left over', 1]] as $k => [$name, $good]) {
            $out[] = ['label' => $name, 'value' => money($now[$k])] + ($was ? $this->change((float) $now[$k], (float) $was[$k], $good) : []);
        }

        return $out;
    }
}
