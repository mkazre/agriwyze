<?php

namespace App\Services;

use App\Models;
use App\Models\Cycle;
use App\Support\Access;
use App\Support\Medicine;
use App\Support\Modules;
use Illuminate\Support\Facades\DB;

/** Ready-made records for the lists a farmer would otherwise have to fill in from nothing. */
class Suggest
{
    public function __construct(private Programme $programme, private FeedPlan $plans) {}

    /** @return array<string, array{title: string, why: string, data: array}> what is worth adding and is not there yet */
    public function for(string $module): array
    {
        if (! app(\App\Support\Access::class)->has('suggest')) {
            return [];
        }
        return match ($module) {
            'items' => $this->items(), 'recipes' => $this->recipes(), 'budgets' => $this->budgets(),
            'reminders' => $this->reminders(), 'alert-rules' => $this->alerts(), default => [],
        };
    }

    private function cycles()
    {
        return Cycle::where('status', 'active')->get();
    }

    private function plan(Cycle $c): ?array
    {
        return FeedPlan::has($c->enterprise) ? $this->plans->make($c->enterprise, FeedPlan::forCycle($c)) : null;
    }

    private function items(): array
    {
        $have = Models\Item::pluck('name')->map(fn ($n) => strtolower($n))->flip();
        $out = [];
        $kg = [];
        foreach ($this->cycles() as $c) {
            foreach ($this->plan($c)['buy'] ?? [] as $k => $b) {
                if (! $b['own'] && ! $b['grazed'] && $b['kg'] > 0) {
                    $kg[$k] = ['name' => $b['name'], 'week' => ($kg[$k]['week'] ?? 0) + $b['kg'] / $this->plan($c)['days'] * 7];
                }
            }
        }
        foreach ($kg as $k => $f) {
            $level = (int) max(10, ceil($f['week'] / 10) * 10);
            $out["feed-{$k}"] = ['title' => $f['name'], 'why' => "Warns you when a week of feed is left ({$level} kg).", 'data' => ['name' => $f['name'], 'category' => 'feed', 'unit' => 'kg', 'reorder_level' => $level]];
        }
        foreach ($this->programme->shopping(60)['buy'] as $k => $s) {
            $m = Medicine::find($k);
            $e = $this->cycles()->first(fn ($c) => Medicine::dose($k, $c->enterprise));
            $d = $e ? Medicine::dose($k, $e->enterprise) : null;
            $out["med-{$k}"] = ['title' => $m['name'], 'why' => 'Needed within 60 days'.($s['amount'] ? ": {$s['amount']}" : '').'.', 'data' => ['name' => $m['name'], 'category' => ['spray' => 'chemical', 'dip' => 'chemical', 'fertiliser' => 'fertiliser'][$m['kind']] ?? 'medicine',
                'unit' => $d ? (['mg' => 'ml', 'dose' => 'doses'][$d['unit']] ?? $d['unit']) : 'each', 'reorder_level' => 0, 'active_ingredient' => \Illuminate\Support\Str::limit($m['active'], 190, ''), 'withdrawal_days' => $d['wait'] ?? null, 'milk_egg_withdrawal_days' => $d['milk'] ?? null]];
        }

        return array_filter($out, fn ($x) => ! isset($have[strtolower($x['data']['name'])]));
    }

    private function recipes(): array
    {
        $have = Models\Recipe::pluck('name')->flip();
        $out = [];
        foreach ($this->cycles()->pluck('enterprise')->merge(app(\App\Support\CurrentFarm::class)->farm->enterprises ?? [])->unique() as $e) {
            foreach (config("feeding.guides.{$e}.mixes", []) as $k) {
                $mix = FeedPlan::mix($k);
                $out[$k] = ['title' => $mix['name'], 'why' => 'For your '.strtolower(config("enterprises.types.{$e}.name")).". About {$mix['protein']}% protein. We add its ingredients to your stock list, and you fill in what you paid.", 'data' => ['name' => $mix['name'], 'parts' => $mix['parts']]];
            }
        }

        return array_filter($out, fn ($x) => ! isset($have[$x['data']['name']]));
    }

    private function budgets(): array
    {
        $account = Models\Account::pluck('id', 'code');
        $have = Models\Budget::get()->map(fn ($b) => "{$b->cycle_id}-{$b->account_id}")->flip();
        $out = [];
        foreach ($this->cycles() as $c) {
            $put = function (string $code, float $amount, string $why) use (&$out, $account, $have, $c) {
                if ($amount >= 1 && isset($account[$code]) && ! isset($have["{$c->id}-{$account[$code]}"])) {
                    $out["{$c->id}-{$code}"] ??= ['title' => $c->name.': '.lcfirst(config("farm.chart_of_accounts.{$code}.0")).' '.money(round($amount)), 'why' => $why, 'data' => ['cycle_id' => $c->id, 'account_id' => $account[$code], 'amount' => round($amount)]];
                }
            };
            // What the last finished batch of the same kind really cost says more than any plan.
            $last = Cycle::where('enterprise', $c->enterprise)->where('status', 'closed')->latest('ended_on')->first();
            $size = fn ($x) => (float) ($x->quantity ?: $x->hectares);
            if ($last && $size($last) > 0) {
                foreach (app(CycleMetrics::class)->for($last)['pl']['direct'] ?? [] as $r) {
                    $put($r->code, (float) $r->amount * $size($c) / $size($last), "Your last one, {$last->name}, scaled to this size.");
                }
            }
            if ($p = $this->plan($c)) {
                $days = $c->expected_end_on ? max(1, (int) $c->started_on->diffInDays($c->expected_end_on)) : 365;
                $put('5000', $p['phases'] ? $p['cost'] : $p['cost'] / 30 * $days, $p['phases'] ? 'From your feeding plan, for the whole batch.' : ($c->expected_end_on ? 'From your feeding plan, until the end date.' : 'From your feeding plan, for one year.'));
            }
        }

        return $out;
    }

    private function reminders(): array
    {
        $have = Models\Reminder::pluck('title')->flip();
        $day = fn (string $title, string $details, string $time, string $repeat = 'daily') => ['title' => $title, 'why' => "{$details} ".(['daily' => 'Every day', 'weekly' => 'Every week', 'monthly' => 'Every month'][$repeat])." at {$time}.", 'data' => ['title' => $title, 'details' => $details, 'time' => $time, 'repeat' => $repeat, 'starts_on' => today()->toDateString(), 'active' => 1]];
        $out = [
            'walk' => $day('Walk past every animal and field', 'Look for one that stands alone, does not eat, or a leaf that changed.', '06:30'),
            'record' => $day('Write today\'s record', 'Deaths, feed, eggs, milk or rain. It takes two minutes and feeds every report.', '17:00'),
            'money' => $day('Write down the week\'s money', 'What you sold and what you bought.', '18:00', 'weekly'),
            'clean' => $day('Wash drinkers and troughs', 'Most stomach trouble starts in dirty water.', '07:00', 'weekly'),
        ];
        if ($this->cycles()->contains(fn ($c) => count(config("growth.{$c->enterprise}.weight", [])) > 1)) {
            $out['weigh'] = $day('Weigh a few animals', 'Weigh the same number each time and write down the average.', '08:00', 'weekly');
        }

        return array_filter($out, fn ($x) => ! isset($have[$x['title']]));
    }

    private function alerts(): array
    {
        $have = Models\AlertRule::get()->map(fn ($r) => "{$r->device_id}-{$r->metric}-{$r->operator}")->flip();
        $out = [];
        foreach (Models\Device::with('cycle')->where('active', true)->get() as $d) {
            $seen = Models\Reading::where('device_id', $d->id)->latest('id')->take(200)->pluck('metric')->unique();
            $e = $d->cycle?->enterprise;
            $born = $e === 'broilers' || $e === 'layers' || $e === 'roadrunners' || $e === 'turkeys' ? $d->cycle->age() : null;
            $rows = [
                'temperature' => $born !== null && $born < 14 ? [['lt', 28, 'Chicks are cold. Check the brooder now'], ['gt', 35, 'Chicks are too hot. Raise the brooder and open the curtain']] : ($e ? [['gt', 32, 'Heat stress. Give cool water, open the sides and wet the roof']] : []),
                'ammonia' => [['gt', 20, 'Bad air. Open the curtains and turn or change wet litter']],
                'soil_moisture' => [['lt', 20, 'Dry soil. Water today']],
                'grain_moisture' => [['gt', 13, 'Too wet to store. Dry it before you bag it']],
            ];
            foreach ($seen as $metric) {
                foreach ($rows[$metric] ?? [] as [$op, $limit, $do]) {
                    if (! isset($have["{$d->id}-{$metric}-{$op}"])) {
                        $out["{$d->id}-{$metric}-{$op}"] = ['title' => "{$d->name}: ".strtolower(config("devices.metrics.{$metric}.0")).($op === 'gt' ? ' above ' : ' below ').$limit.config("devices.metrics.{$metric}.1"), 'why' => $do.'.', 'data' => ['device_id' => $d->id, 'metric' => $metric, 'operator' => $op, 'threshold' => $limit, 'cooldown_minutes' => 60, 'action' => $do, 'active' => 1]];
                    }
                }
            }
        }

        return $out;
    }

    public function add(string $module, string $key): void
    {
        $s = $this->for($module)[$key] ?? abort(422, 'This one is already on your list.');
        DB::transaction(function () use ($module, $s) {
            if ($module !== 'recipes') {
                Modules::all()[$module]['model']::create($s['data']);

                return;
            }
            $recipe = Models\Recipe::create(['name' => $s['data']['name'], 'kind' => 'feed', 'yield_quantity' => 100, 'yield_unit' => 'kg', 'method' => implode("\n", config('feeding.mix_steps'))]);
            foreach ($s['data']['parts'] as $name => $kg) {
                $item = Models\Item::whereRaw('LOWER(name) = ?', [strtolower($name)])->first() ?? app(Access::class)->without(fn () => Models\Item::create(['name' => $name, 'category' => 'feed', 'unit' => 'kg', 'reorder_level' => 0]));
                $recipe->ingredients()->create(['item_id' => $item->id, 'quantity' => $kg]);
            }
        });
    }
}
