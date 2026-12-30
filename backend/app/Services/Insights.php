<?php

namespace App\Services;

use App\Models;
use App\Models\Cycle;
use App\Support\CurrentFarm;
use App\Support\Growth;
use App\Support\Place;

/**
 * What the farm's own records say, compared with what good farmers reach, the month and the place.
 * Every finding has a number behind it and one thing to do. The AI report builds on these.
 */
class Insights
{
    public const THEMES = ['money' => ['Money', 'wallet'], 'growth' => ['Growth', 'up'], 'harvest' => ['Harvest', 'wheat'], 'losses' => ['Losses', 'alert'], 'health' => ['Health', 'drop'], 'weather' => ['Weather', 'rain'], 'season' => ['Time of year', 'calendar'], 'place' => ['Your area', 'flag']];

    private const RANK = ['critical' => 0, 'warning' => 1, 'good' => 2, 'info' => 3];

    private array $out = [];

    public function __construct(private CycleMetrics $metrics, private Reports $reports, private Programme $programme, private CurrentFarm $at, private Weather\Weather $weather, private Weather\Advice $sky) {}

    private function add(string $theme, string $level, string $title, string $why, string $do, string $url, ?string $link = null): void
    {
        $this->out[] = compact('theme', 'level', 'title', 'why', 'do', 'url') + ['link' => $link ?? 'Open'];
    }

    /** @return list<array{theme: string, level: string, title: string, why: string, do: string, url: string, link: string}> most urgent first */
    public function all(bool $finance): array
    {
        $this->out = [];
        $cycles = Cycle::where('status', 'active')->get();
        foreach ($cycles as $c) {
            $this->batch($c, $this->metrics->for($c), $finance);
        }
        if ($finance) {
            $this->money();
        }
        $this->health($cycles);
        $this->weather($finance);
        array_push($this->out, ...app(Live\Live::class)->findings());
        $this->season($cycles);
        $this->place($cycles);
        usort($this->out, fn ($a, $b) => self::RANK[$a['level']] <=> self::RANK[$b['level']]);

        return $this->out;
    }

    private function batch(Cycle $c, array $m, bool $finance): void
    {
        $url = "/admin/cycles/{$c->id}";
        $k = $m['kpis'];
        $name = $c->name;
        $records = $c->dailyRecords()->orderBy('date')->get();
        $age = $c->age();
        $alive = $m['alive'];
        $engine = $c->definition()['engine'] ?? 'herd';

        // ---- Growth ----
        $weighed = $records->whereNotNull('avg_weight_kg')->last();
        $ages = count(config("growth.{$c->enterprise}.weight", [])) > 1;
        if ($ages && $weighed && ($want = Growth::at($c->enterprise, 'weight', $c->age($weighed->date))) > 0) {
            $share = (int) round($weighed->avg_weight_kg / $want * 100);
            $facts = 'They weighed '.self::kg($weighed->avg_weight_kg).' on '.$weighed->date->format('j M').'. At that age we expect '.self::kg($want).'.';
            if ($share < 90) {
                $this->add('growth', $share < 80 ? 'critical' : 'warning', "{$name} is ".(100 - $share).'% lighter than it should be', $facts, 'Check clean water first, then feed space, heat and droppings. Weigh again in 3 days. If birds or animals look ill, scan them.', $url);
            } elseif ($share >= 100) {
                $this->add('growth', 'good', "{$name} is growing as well as the best", $facts, 'Keep to the same feed and times. Write down what you did, so you can do it again.', $url);
            }
        }
        if ($ages && $engine !== 'layer' && $records->isNotEmpty() && (! $weighed || $weighed->date->lt(today()->subDays(10))) && $age > 7) {
            $this->add('growth', 'info', "Weigh a sample of {$name}", $weighed ? 'The last weighing was on '.$weighed->date->format('j M').'.' : 'There is no weight yet.', 'Weigh 30 animals from different corners. We compare them with the weight for their age.', $url.'#record', 'Record it');
        }
        if (isset($k['adg']) && $k['adg']['value'] <= 0) {
            $this->add('growth', 'critical', "Animals in {$name} are losing weight", 'Average daily gain is '.$k['adg']['value'].' kg.', 'Look at grazing and worms first. In the dry months give a protein lick.', '/admin/feeding/'.$c->enterprise, 'See what to feed');
        }

        // ---- Feed and water: they stop eating a day or two before they look ill ----
        $last = $records->where('date', '>=', today()->subDays(3));
        foreach (['feed_kg' => ['feed', 1000, 'eating'], 'water_l' => ['water', 1, 'drinking']] as $field => [$what, $per, $verb]) {
            $avg = $last->whereNotNull($field)->avg($field);
            $want = $ages ? Growth::at($c->enterprise, $what, $age) : null;
            if ($avg && $want && $alive && $engine !== 'fish') {
                $share = (int) round($avg / ($want * $alive / $per) * 100);
                if ($share < 80) {
                    $this->add('health', 'warning', "{$name} is {$verb} less than it should", 'About '.$share.'% of what is normal at this age. This often shows a day or two before animals look ill.', 'Check water flow, heat and feed quality. Look for droopy animals and scan them.', '/admin/doctor?cycle='.$c->id, 'Scan with the Doctor');
                } elseif ($field === 'feed_kg' && $share > 125) {
                    $this->add('losses', 'warning', "{$name} uses ".($share - 100).'% more feed than normal', 'Animals of this age do not eat that much. The rest is wasted, eaten by rats, or taken.', 'Hang feeders at back height, fill them only one third, and lock the feed room.', $url);
                }
            }
        }

        // ---- Eggs and milk ----
        if (isset($k['hen_day']) && ($want = Growth::at($c->enterprise, 'lay', $age)) > 20) {
            $gap = round($want - $k['hen_day']['value']);
            if ($gap >= 8) {
                $lost = (int) round($gap * $alive / 100);
                $this->add('harvest', $gap >= 20 ? 'critical' : 'warning', "{$name} lays {$k['hen_day']['value']}%, and should lay ".round($want).'%', "That is about {$lost} eggs a day that you do not get.", 'Check for 16 hours of light, clean water and layer feed. Then look for mites at night and for sick birds.', $url);
            } elseif ($gap <= 0) {
                $this->add('harvest', 'good', "{$name} lays {$k['hen_day']['value']}%, on target for its age", 'Good flocks reach '.round($want).'% at this age.', 'Keep light, water and feed the same every day.', $url);
            }
        }
        if ($engine === 'dairy') {
            $now = $records->where('date', '>', today()->subDays(7))->avg('milk_l');
            $then = $records->where('date', '<=', today()->subDays(7))->where('date', '>', today()->subDays(14))->avg('milk_l');
            if ($now && $then && $now < $then * 0.9) {
                $this->add('harvest', 'warning', 'Milk fell by '.round((1 - $now / $then) * 100).'% this week', 'From '.round($then).' to '.round($now).' litres a day.', 'Check water first: a cow in milk drinks 60 litres or more. Then test for mastitis, and check the meal you give.', '/admin/feeding/dairy', 'See what to feed');
            }
        }

        // ---- Losses ----
        $dead3 = (int) $last->sum('deaths');
        if ($c->quantity >= 20 && $dead3 >= max(2, $alive * 0.01)) {
            $this->add('losses', 'critical', "{$dead3} deaths in {$name} in 3 days", 'More than 1 in 100 in three days is not normal.', 'Keep the dead apart, open one with a vet, and scan a sick one now. Do not sell or move any until you know why.', '/admin/doctor?cycle='.$c->id, 'Scan with the Doctor');
        } elseif (isset($k['mortality']) && $k['mortality']['state'] === 'critical') {
            $this->add('losses', 'warning', "{$name} has lost {$k['mortality']['value']}%", 'Good farmers stay under '.($c->definition()['target_mortality'] ?? 5).'%.', 'Look at which days had the deaths. Early deaths come from cold and thirst. Late ones come from disease and heat.', $url);
        } elseif (isset($k['mortality']) && $k['mortality']['value'] <= ($c->definition()['target_mortality'] ?? 5) / 2 && $records->count() >= 14) {
            $this->add('losses', 'good', "Very few losses in {$name}: {$k['mortality']['value']}%", 'Good farmers stay under '.($c->definition()['target_mortality'] ?? 5).'%.', 'Your daily care works. Keep the vaccines on time.', $url);
        }
        if (isset($k['broken']) && $k['broken']['value'] > 3) {
            $this->add('losses', 'warning', "{$k['broken']['value']}% of eggs in {$name} are broken", 'Under 2% is normal.', 'Collect eggs 4 times a day, put more litter in the nests, and check that the feed is layer feed.', $url);
        }
        if (isset($k['loss']) && $k['loss']['value'] > 5) {
            $reason = $c->harvests()->selectRaw('loss_reason, SUM(loss_kg) AS kg')->whereNotNull('loss_reason')->groupBy('loss_reason')->orderByDesc('kg')->first();
            $this->add('losses', 'warning', "{$k['loss']['value']}% of the harvest of {$name} was lost", $reason ? 'The main reason was '.str_replace('_', ' ', $reason->loss_reason).', '.round($reason->kg).' kg.' : 'No reasons were written down.', 'Harvest in the cool of the day, keep it in shade, and use crates, not sacks.', $url);
        }

        // ---- Harvest ahead ----
        if ($engine === 'crop' && $c->expected_end_on) {
            $left = (int) today()->diffInDays($c->expected_end_on, false);
            if ($left >= 0 && $left <= 28) {
                $kg = $c->target_yield ?: 0;
                $this->add('harvest', 'info', "{$name} is ready in about {$left} days", $kg ? 'At a good yield that is '.number_format($kg).' kg.' : 'Work out how much you expect.', 'Call three buyers now and compare what is left after transport. Book crates and people.', '/admin/m/market-prices/new', 'Note a price');
            }
            if (isset($k['yield_ha']) && $k['yield_ha']['value'] && $left < 0) {
                $share = (int) round($k['yield_ha']['value'] / ($c->definition()['target_yield_ha'] ?? 1) * 100);
                $this->add('harvest', $share >= 90 ? 'good' : ($share < 60 ? 'warning' : 'info'), "{$name} gave {$share}% of a good yield", number_format($k['yield_ha']['value']).' kg for each hectare. Good farmers reach '.number_format($c->definition()['target_yield_ha'] ?? 0).'.', $share >= 90 ? 'Write down the variety and dates, and do the same again.' : 'The usual reasons are late planting, too few plants, weeds in the first month, and too little top dressing.', $url);
            }
        }

        // ---- Money for this batch ----
        if ($finance) {
            if (isset($k['unit_cost']) && $c->target_price > 0 && $k['unit_cost']['state'] !== null) {
                $gap = $c->target_price - $k['unit_cost']['value'];
                $this->add('money', $gap > 0 ? 'good' : 'critical', $gap > 0 ? "{$name} earns ".money($gap).' on each unit' : "{$name} costs more than you will sell it for", 'It costs '.kpi($k['unit_cost']).' so far. You plan to sell at '.money($c->target_price).'.', $gap > 0 ? 'Hold the price. Do not sell below cost just to clear space.' : 'Find a better price, sell on the best day, or cut the biggest cost. Use "Sell now or wait".', $gap > 0 ? $url : '/admin/tools', $gap > 0 ? 'Open' : 'Open the calculators');
            }
            if ($m['budget'] > 0 && $m['pl']['total_cost'] > $m['budget']) {
                $this->add('money', 'warning', "{$name} is ".money($m['pl']['total_cost'] - $m['budget']).' over budget', 'You planned '.money($m['budget']).' and spent '.money($m['pl']['total_cost']).'.', 'See which line went over, and stop there first.', $url);
            }
            if ($engine === 'broiler' && $alive && ($c->definition()['days'] ?? null) && ! ($k['income']['value'] ?? 0)) {
                $w = Growth::at($c->enterprise, 'weight', $c->definition()['days']);
                $price = $c->target_price ?: null;
                if ($price) {
                    $this->add('money', 'info', "{$name} could bring in about ".money($alive * $w * $price), number_format($alive).' birds at '.self::kg($w).' and '.money($price).' a kilogram.', 'Lock in buyers a week before they are ready. Each extra day costs '.money($alive * (Growth::at($c->enterprise, 'feed', $c->definition()['days']) ?? 0) / 1000 * 0.6).' in feed.', $url);
                }
            }
        }
    }

    private function money(): void
    {
        $cash = (float) $this->reports->balances(null, null)->where('group', 'cash')->sum('balance');
        $three = $this->reports->profitAndLoss(today()->subDays(90)->toDateString(), null);
        $aMonth = $three['total_cost'] / 3;
        if ($aMonth > 0) {
            $weeks = $cash / $aMonth * 4.3;
            if ($weeks < 8) {
                $this->add('money', $weeks < 3 ? 'critical' : 'warning', $weeks <= 0 ? 'You have no cash left' : 'Your cash lasts about '.max(1, round($weeks)).' weeks', 'You have '.money($cash).' and spend about '.money($aMonth).' a month.', 'Collect what customers owe you, sell what is ready, and hold back what can wait.', '/admin/finance/forecast', 'See the forecast');
            }
            $all = $three['direct']->concat($three['overhead']);
            $top = $all->sortByDesc('amount')->first();
            $share = $top ? round($top->amount / $three['total_cost'] * 100) : 0;
            if ($top && $share >= 40) {
                $this->add('money', 'info', "{$top->name} takes {$share}% of your costs", money($top->amount).' in the last 90 days.', 'Saving one tenth here gives you '.money($top->amount / 10).'. Ask for a price for 3 months at once, or mix your own feed.', '/admin/finance/reports/profit-and-loss', 'See the report');
            }
            $this->add('money', $three['net'] >= 0 ? 'good' : 'warning', $three['net'] >= 0 ? 'You made '.money($three['net']).' in 90 days' : 'You spent '.money(-$three['net']).' more than you earned in 90 days', 'Money in '.money($three['total_income']).', money out '.money($three['total_cost']).'.', $three['net'] >= 0 ? 'Put a part of it aside for the next batch before you spend it.' : 'This is normal while animals or crops still grow. If nothing is growing, find the batch that loses money.', '/admin/finance/reports/enterprise-margins', 'Compare batches');
        }
        $late = $this->reports->aged('sale');
        $owed = (float) $late->sum('total');
        if ($owed > 0) {
            $this->add('money', 'warning', 'Customers owe you '.money($owed), 'Money that is owed cannot buy feed.', 'Call the one who owes the most today. Ask for half before the next delivery.', '/admin/finance/invoices/sale', 'See who owes');
        }
        $prices = Models\MarketPrice::whereDate('date', '>=', today()->subDays(30))->get()->groupBy(fn ($p) => strtolower($p->product));
        foreach ($prices as $rows) {
            $best = $rows->sortByDesc('net_price')->first();
            $low = $rows->sortBy('net_price')->first();
            if ($rows->pluck('market')->unique()->count() > 1 && $low->net_price > 0 && $best->net_price > $low->net_price * 1.1) {
                $this->add('money', 'info', "{$best->market} pays best for ".lcfirst($best->product), money($best->net_price)." a {$best->unit} after transport and spoilage, against ".money($low->net_price)." at {$low->market}.", 'Sell there first, and use the price to bargain with the others.', '/admin/m/market-prices', 'Compare prices');
            }
        }
    }

    private function health($cycles): void
    {
        if ($cycles->isEmpty()) {
            return;
        }
        $s = $this->programme->score();
        if ($s['late']) {
            $this->add('health', $s['late'] > 3 ? 'critical' : 'warning', $s['late'].' '.($s['late'] === 1 ? 'job is' : 'jobs are').' late', 'A late vaccine or dip leaves the door open for the diseases that cost the most.', 'Do the vaccines and dips first, today.', '/admin/health', 'See what is late');
        }
        if ($s['percent'] !== null && $s['due'] >= 5) {
            $this->add('health', $s['percent'] >= 90 ? 'good' : ($s['percent'] < 60 ? 'warning' : 'info'), "You did {$s['percent']}% of your jobs on time", "{$s['done']} of {$s['due']} in the last 30 days.", $s['percent'] >= 90 ? 'This is how the best farmers work. Keep going.' : 'Pick a fixed time each morning and tick the list before breakfast.', '/admin/health', 'Open the programme');
        }
        $past = Models\ProgrammeItem::where('state', 'past')->whereHas('cycle', fn ($q) => $q->where('status', 'active'))->count();
        if ($past) {
            $this->add('health', 'warning', "Were these {$past} treatments given before you joined?", 'We do not know, so we cannot tell if your animals are protected.', 'Answer each one with one tap. If a vaccine was missed, we put it on today\'s list.', '/admin/health', 'Answer now');
        }
        $again = Models\Diagnosis::where('status', 'done')->where('created_at', '>=', now()->subDays(120))->get()->groupBy(fn ($d) => strtolower($d->result['diagnosis'] ?? ''))->filter(fn ($g, $n) => $n !== '' && $g->count() >= 3 && ($g->first()->result['cause_type'] ?? '') !== 'healthy');
        foreach ($again as $rows) {
            $this->add('health', 'warning', 'The Doctor found '.$rows->first()->result['diagnosis'].' '.$rows->count().' times', 'When the same illness comes back, the cause is still there.', 'Look at the prevention list on the last scan, and change one thing at a time.', '/admin/doctor/'.$rows->last()->id, 'Open the scan');
        }
    }

    /** The days ahead, the rain so far, and what both mean for the harvest. */
    private function weather(bool $finance): void
    {
        foreach ($this->sky->insights() as $x) {
            $this->add('weather', $x['level'], $x['title'], $x['why'], $x['do'], '/admin/weather', 'See the weather');
        }
        $h = $this->weather->history();
        if (! $h) {
            return;
        }
        $s = $h->soFar();
        if ($s['usual'] >= 100 && ($s['percent'] < 75 || $s['percent'] > 135)) {
            $dry = $s['percent'] < 75;
            $this->add('weather', $dry ? 'warning' : 'info', 'Rain this season is '.$s['percent'].'% of normal', round($s['mm']).' mm fell up to '.$s['to']->format('j M').'. The usual is '.round($s['usual']).' mm.', $dry ? 'Save water, mulch, and buy hay or feed now, before prices rise.' : 'Keep drains open, and check for leaf disease, worms and foot rot more often.', '/admin/weather#season', 'See the season');
        }
        foreach ($this->sky->outlook() as $x) {
            if ($x['share'] < $x['full'] * 0.8) {
                $lost = $x['full'] - $x['share'];
                $this->add('harvest', $x['share'] < $x['full'] * 0.5 ? 'critical' : 'warning', "On rain alone, {$x['cycle']->name} may give ".number_format($x['share']).' kg', 'A full harvest is '.number_format($x['full']).' kg. In a bad year it would be '.number_format($x['bad']).' kg.'.($finance && $x['price'] ? ' The gap is worth about '.money($lost * $x['price']).'.' : ''), 'If you have water, use it now and at flowering. If not, mulch, keep weeds out, and do not promise the full harvest to a buyer.', '/admin/weather#fields', 'See the field');
            }
        }
    }

    private function season($cycles): void
    {
        $mine = $cycles->pluck('enterprise')->unique()->all() ?: ($this->at->farm->enterprises ?? []);
        $now = Season::month(today()->month, $mine);
        foreach (array_slice($now['jobs'], 0, 2) as $j) {
            $this->add('season', 'info', $j['title'], "{$now['title']}: {$j['why']}", 'Put this month\'s jobs on your list with one tap.', '/admin/season', 'See this month');
        }
        $next = Season::month(today()->addMonthNoOverflow()->month, $mine);
        if ($next['jobs']) {
            $this->add('season', 'info', "Get ready for {$next['title']}: ".lcfirst($next['name']), $next['jobs'][0]['title'].'. '.$next['jobs'][0]['why'], 'Order what you need now, before everyone else does.', "/admin/season/{$next['month']}", 'See next month');
        }
    }

    private function place($cycles): void
    {
        if (! app(\App\Support\Access::class)->has('place')) {
            return;
        }
        $farm = $this->at->farm;
        $z = Place::of($farm);
        if (! $z) {
            $this->add('place', 'info', 'Tell us which rainfall region you are in', 'Then we can say what suits your land and what is risky.', 'Choose it in Settings. It takes a few seconds.', '/admin/settings', 'Choose it');

            return;
        }
        $names = fn (array $k) => implode(', ', array_map(fn ($e) => lcfirst(config("enterprises.types.{$e}.name")), $k));
        $this->add('place', 'info', "Your land: {$z['name']}", $z['rain'].'. '.$z['advice'], 'What does best here: '.$names(array_slice($z['best'], 0, 6)).'.', '/admin/enterprises', 'Start one');
        foreach ($cycles->unique('enterprise') as $c) {
            if (Place::suits($farm, $c->enterprise) === 'hard') {
                $this->add('place', 'warning', $c->definition()['name'].' is risky in '.$z['name'], $z['rain'].' is not what it likes.', 'Keep it small, make sure of water, and put your money in '.$names(array_slice($z['best'], 0, 2)).'.', "/admin/cycles/{$c->id}");
            }
        }
    }

    private static function kg(float $v): string
    {
        return $v < 1 ? round($v * 1000).' g' : round($v, 2).' kg';
    }
}
