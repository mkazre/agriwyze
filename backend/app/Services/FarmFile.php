<?php

namespace App\Services;

use App\Models\Alert;
use App\Models\Animal;
use App\Models\Cycle;
use App\Models\DailyRecord;
use App\Models\FarmReport;
use App\Models\FixedAsset;
use App\Models\Invoice;
use App\Models\Treatment;
use App\Support\Access;
use App\Support\CurrentFarm;
use Illuminate\Support\Str;

/** A report for a bank or insurer, made only from what the farm wrote down. Kept as it was on that day. */
class FarmFile
{
    public const LOANS = ['stock' => 'Animals or birds', 'inputs' => 'Seed, feed or fertiliser', 'equipment' => 'Equipment', 'building' => 'A building, borehole or fence', 'other' => 'Something else'];

    public function __construct(private Reports $reports, private CycleMetrics $metrics, private Programme $programme, private CurrentFarm $at) {}

    public function make(string $kind, array $in): FarmReport
    {
        $f = $this->at->farm;
        $can = app(Access::class);
        $months = $this->reports->monthly(12)->values();
        $used = $months->filter(fn ($m) => $m['income'] || $m['cost']);
        $sheet = $this->reports->balanceSheet(today()->toDateString());
        $first = DailyRecord::min('date');
        $year = DailyRecord::whereDate('date', '>=', today()->subYear())->get(['date', 'cycle_id', 'deaths', 'culls']);
        $cycles = Cycle::where('status', 'active')->get();
        $d = [
            'farm' => ['name' => $f->name, 'region' => $f->region, 'country' => $f->country, 'hectares' => $f->hectares, 'since' => $f->created_at->toDateString(), 'currency' => $f->currency],
            'records' => ['first' => $first ? substr((string) $first, 0, 10) : null, 'days' => $year->pluck('date')->map(fn ($x) => $x->toDateString())->unique()->count(), 'months' => $used->count(), 'jobs' => $this->programme->score(180)['percent'], 'treatments' => Treatment::whereDate('date', '>=', today()->subYear())->count(), 'locked' => $f->books_locked_until?->toDateString()],
            'batches' => $cycles->map(fn ($c) => ['name' => $c->name, 'kind' => $c->definition()['name'] ?? $c->enterprise, 'started' => $c->started_on->toDateString(), 'quantity' => (int) $c->quantity, 'alive' => $c->alive(), 'hectares' => $c->hectares])->all(),
            'losses' => ['deaths' => (int) $year->sum('deaths'), 'culls' => (int) $year->sum('culls'), 'finished' => Cycle::where('status', '!=', 'active')->count()],
        ];
        if ($can->has('finance') && $this->at->allows('finance')) {
            $d['money'] = ['months' => $months->all(), 'income' => round($months->sum('income'), 2), 'cost' => round($months->sum('cost'), 2), 'assets' => $sheet['total_assets'], 'debts' => round($sheet['liabilities']->sum('amount'), 2), 'owed' => round((float) Invoice::where('direction', 'sale')->where('status', 'posted')->get()->sum(fn ($i) => ($i->total - $i->paid) * $i->exchange_rate), 2)];
        }
        if ($kind === 'loan') {
            [$sum, $n, $rate] = [(float) $in['amount'], (int) $in['months'], (float) $in['rate'] / 100 / 12];
            $each = round($rate > 0 ? $sum * $rate / (1 - (1 + $rate) ** -$n) : $sum / $n, 2);
            $left = isset($d['money']) && $used->count() ? round($used->avg(fn ($m) => $m['income'] - $m['cost']), 2) : null;
            $bad = $left === null ? null : round($used->avg(fn ($m) => $m['income'] * .7 - $m['cost']), 2);
            $d['loan'] = ['for' => self::LOANS[$in['for']], 'about' => $in['about'] ?? null, 'amount' => $sum, 'months' => $n, 'rate' => (float) $in['rate'], 'each' => $each, 'back' => round($each * $n, 2), 'left' => $left, 'bad' => $bad];
        } else {
            $d['cover'] = [
                'about' => $in['about'] ?? null,
                'animals' => Animal::where('status', 'active')->selectRaw('species, COUNT(*) AS n')->groupBy('species')->pluck('n', 'species')->all(),
                'assets' => FixedAsset::orderBy('name')->limit(60)->get()->map(fn ($a) => ['name' => $a->name, 'cost' => (float) $a->cost])->all(),
                'warnings' => Alert::where('level', 'critical')->where('created_at', '>', now()->subYear())->count(),
                'months' => $year->groupBy(fn ($r) => $r->date->format('Y-m'))->map(fn ($g) => (int) $g->sum('deaths'))->sortKeys()->all(),
            ];
        }
        // As the database gives it back, so the mark is the same later.
        $d = json_decode(json_encode($d), true);

        return FarmReport::create(['user_id' => auth()->id(), 'kind' => $kind, 'code' => strtoupper(Str::random(12)), 'data' => $d, 'mark' => FarmReport::markOf($d), 'until' => today()->addDays(60)]);
    }
}
