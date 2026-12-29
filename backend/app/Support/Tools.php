<?php

namespace App\Support;

/**
 * Farm profit calculators. One definition drives the admin panel, the public
 * website and the mobile app. Inputs: [key, label, default, unit].
 */
class Tools
{
    public static function all(): array
    {
        $t = fn ($name, $group, $about, $inputs, $run) => compact('name', 'group', 'about', 'inputs', 'run');
        $m = fn ($v) => ($v < 0 ? '-$' : '$').number_format(abs($v), 2);
        $d = fn ($a, $b) => $b == 0 ? 0 : $a / $b;

        return [
            'sell-or-wait' => $t('Sell now or wait', 'Selling', 'What one more day on feed earns or costs you.',
                [['birds', 'Animals on hand', 500, 'head'], ['weight', 'Average weight', 2, 'kg'], ['gain', 'Weight gain per day', 0.085, 'kg'], ['price', 'Selling price', 2.4, '$/kg live'], ['feed', 'Feed per animal per day', 0.17, 'kg'], ['feed_price', 'Feed price', 0.62, '$/kg'], ['deaths', 'Daily death rate', 0.1, '%'], ['other', 'Other cost per day, whole group', 6, '$']],
                function ($i) use ($m) {
                    $now = $i['birds'] * $i['weight'] * $i['price'];
                    $next = $i['birds'] * (1 - $i['deaths'] / 100) * ($i['weight'] + $i['gain']) * $i['price'] - $i['birds'] * $i['feed'] * $i['feed_price'] - $i['other'];

                    return [['Value today', $m($now)], ['Net value tomorrow', $m($next)], ['One more day earns', $m($next - $now)], ['Advice', $next > $now ? 'Waiting still pays. Check again tomorrow.' : 'Sell now. Every extra day loses money.']];
                }),
            'break-even' => $t('Break-even price', 'Selling', 'The lowest price that covers your costs, and the price for your target profit.',
                [['cost', 'Total cost', 1200, '$'], ['yield', 'Expected yield', 3000, 'units'], ['loss', 'Losses before sale', 8, '%'], ['profit', 'Profit wanted on cost', 30, '%']],
                function ($i) use ($m, $d) {
                    $sold = $i['yield'] * (1 - $i['loss'] / 100);

                    return [['Units you will actually sell', number_format($sold)], ['Break-even price', $m($d($i['cost'], $sold))], ['Price for your profit', $m($d($i['cost'] * (1 + $i['profit'] / 100), $sold))], ['Cost of the losses', $m($i['cost'] * $i['loss'] / 100)]];
                }),
            'market-choice' => $t('Farm gate or far market', 'Selling', 'Compares two markets after transport, commission and spoilage.',
                [['qty', 'Quantity', 1000, 'kg'], ['near', 'Farm gate price', 0.5, '$/kg'], ['far', 'Far market price', 0.75, '$/kg'], ['transport', 'Transport, whole load', 90, '$'], ['commission', 'Commission', 10, '%'], ['spoil', 'Spoilage on the way', 6, '%']],
                function ($i) use ($m, $d) {
                    $near = $i['qty'] * $i['near'];
                    $keep = $i['qty'] * (1 - $i['spoil'] / 100) * (1 - $i['commission'] / 100);
                    $far = $keep * $i['far'] - $i['transport'];

                    return [['Farm gate earns', $m($near)], ['Far market earns', $m($far)], ['Far price needed to match', $m($d($near + $i['transport'], $keep)).' per kg'], ['Advice', $far > $near ? 'The far market pays '.$m($far - $near).' more.' : 'Sell at the farm gate. You keep '.$m($near - $far).' more.']];
                }),
            'store-or-sell' => $t('Store grain or sell now', 'Selling', 'Whether a later price beats storage costs, weevils and the cost of money.',
                [['tonnes', 'Grain', 10, 't'], ['now', 'Price now', 280, '$/t'], ['later', 'Expected later price', 360, '$/t'], ['months', 'Months stored', 5, 'months'], ['storage', 'Storage cost', 3, '$/t per month'], ['loss', 'Weight loss', 1, '% per month'], ['interest', 'Cost of money', 2, '% per month']],
                function ($i) use ($m, $d) {
                    $now = $i['tonnes'] * $i['now'];
                    $left = $i['tonnes'] * pow(1 - $i['loss'] / 100, $i['months']);
                    $costs = $i['tonnes'] * $i['storage'] * $i['months'] + $now * $i['interest'] / 100 * $i['months'];
                    $gain = $left * $i['later'] - $costs - $now;

                    return [['Gain from storing', $m($gain)], ['Grain left to sell', number_format($left, 2).' t'], ['Price needed to break even', $m($d($now + $costs, $left)).' per t'], ['Advice', $gain > 0 ? 'Storing pays if you trust that price.' : 'Sell now.']];
                }),
            'wet-grain' => $t('Wet grain price check', 'Selling', 'Water weight in grain, so you are not underpaid or overcharged.',
                [['kg', 'Weight at intake', 1000, 'kg'], ['wet', 'Moisture now', 17, '%'], ['dry', 'Standard moisture', 12.5, '%'], ['price', 'Price at standard moisture', 0.3, '$/kg'], ['drying', 'Drying cost', 0.01, '$/kg']],
                function ($i) use ($m, $d) {
                    $dry = $i['kg'] * $d(100 - $i['wet'], 100 - $i['dry']);

                    return [['Dry equivalent weight', number_format($dry, 1).' kg'], ['Water to remove', number_format($i['kg'] - $dry, 1).' kg'], ['Fair price for wet grain', $m($d($dry * $i['price'] - $i['kg'] * $i['drying'], $i['kg'])).' per kg']];
                }),
            'maize-parity' => $t('Input price in maize', 'Buying', 'Turns any input price into bags of maize, so price rises are easy to see.',
                [['input', 'Price of the input', 38, '$'], ['maize', 'Maize price', 0.3, '$/kg'], ['response', 'Extra maize the input gives', 250, 'kg']],
                fn ($i) => [['Costs you', number_format($d($i['input'], $i['maize'] * 50), 1).' bags of maize (50 kg)'], ['Return per $1 spent', $m($d($i['response'] * $i['maize'], $i['input']))], ['Advice', $d($i['response'] * $i['maize'], $i['input']) >= 2 ? 'Good value: it returns at least double.' : 'Risky: aim for a return of at least $2 for every $1.']]),
            'group-buy' => $t('Group buying saving', 'Buying', 'What each member saves by ordering together.',
                [['members', 'Farmers', 12, ''], ['each', 'Units each', 6, 'bags'], ['retail', 'Price alone', 38, '$'], ['bulk', 'Bulk price', 32, '$'], ['truck', 'Truck hire', 140, '$']],
                fn ($i) => [['Landed price each', $m($i['bulk'] + $d($i['truck'], $i['members'] * $i['each']))], ['Saving per farmer', $m(($i['retail'] - $i['bulk']) * $i['each'] - $d($i['truck'], $i['members']))], ['Members needed to break even', ($i['retail'] - $i['bulk']) * $i['each'] > 0 ? (string) ceil($i['truck'] / (($i['retail'] - $i['bulk']) * $i['each'])) : 'Never: bulk is not cheaper']]),
            'plant-population' => $t('Plant population and seed', 'Crops', 'Seed to buy for your real spacing and germination.',
                [['ha', 'Area', 1, 'ha'], ['row', 'Between rows', 75, 'cm'], ['plant', 'In the row', 30, 'cm'], ['germ', 'Germination', 90, '%'], ['tgw', 'Weight of 1,000 seeds', 350, 'g']],
                function ($i) use ($d) {
                    $pop = $d($i['ha'] * 1e8, $i['row'] * $i['plant']);
                    $seed = $d($pop, $i['germ'] / 100);

                    return [['Plants', number_format($pop)], ['Seeds to plant', number_format($seed)], ['Seed to buy', number_format($seed * $i['tgw'] / 1e6, 1).' kg']];
                }),
            'sprayer' => $t('Knapsack calibration', 'Crops', 'Spray plain water on a test strip, then get the exact dose per tank.',
                [['water', 'Water used on test strip', 1.2, 'L'], ['length', 'Strip length', 50, 'm'], ['width', 'Spray width', 1, 'm'], ['tank', 'Tank size', 16, 'L'], ['dose', 'Label dose', 500, 'ml/ha'], ['area', 'Area to spray', 0.4, 'ha']],
                function ($i) use ($d) {
                    $rate = $d($i['water'] * 10000, $i['length'] * $i['width']);

                    return [['Your spray volume', number_format($rate).' L/ha'], ['Product per tank', number_format($d($i['tank'], $rate) * $i['dose'], 1).' ml'], ['Tanks needed', number_format($d($rate * $i['area'], $i['tank']), 1)], ['Product for the job', number_format($i['dose'] * $i['area']).' ml']];
                }),
            'irrigation' => $t('Irrigation run time', 'Crops', 'Hours to run for what the crop used.',
                [['et', 'Daily water loss (ET0)', 5.5, 'mm'], ['kc', 'Crop factor (Kc)', 1.05, ''], ['days', 'Days since last irrigation', 3, 'days'], ['rain', 'Useful rain', 4, 'mm'], ['ha', 'Area', 0.5, 'ha'], ['flow', 'Pump flow', 9, 'm³/h'], ['eff', 'System efficiency', 85, '%']],
                function ($i) use ($d) {
                    $need = max(0, $i['et'] * $i['kc'] * $i['days'] - $i['rain']);
                    $m3 = $d($need * 10 * $i['ha'], $i['eff'] / 100);

                    return [['Water needed', number_format($need, 1).' mm'], ['Volume to pump', number_format($m3, 1).' m³'], ['Run time', number_format($d($m3, $i['flow']), 1).' hours']];
                }),
            'steady-income' => $t('Steady harvest planner', 'Crops', 'How to split plantings so you sell every week, not once.',
                [['weekly', 'Weekly sales wanted', 400, 'kg'], ['yield', 'Yield', 25000, 'kg/ha'], ['pick', 'Weeks one planting is picked', 4, 'weeks'], ['grow', 'Weeks from planting to first pick', 7, 'weeks']],
                function ($i) use ($d) {
                    $area = $d($i['weekly'] * $i['pick'], $i['yield']);

                    return [['Plant every', number_format($i['pick']).' weeks'], ['Area each time', number_format($area * 10000).' m²'], ['Total land in use', number_format($area * 10000 * ceil($d($i['grow'] + $i['pick'], $i['pick']))).' m²']];
                }),
            'weigh-band' => $t('Weigh with a tape', 'Animals', 'Live weight of cattle from two measurements. No scale needed; expect about 10% error.',
                [['girth', 'Heart girth', 165, 'cm'], ['length', 'Body length, shoulder to pin bone', 140, 'cm'], ['price', 'Live price', 1.8, '$/kg']],
                function ($i) use ($m) {
                    $kg = $i['girth'] ** 2 * $i['length'] / 10840;

                    return [['Estimated weight', number_format($kg).' kg'], ['Likely range', number_format($kg * 0.9).' to '.number_format($kg * 1.1).' kg'], ['Value', $m($kg * $i['price'])], ['Warning', 'Do not use this estimate alone to set medicine doses.']];
                }),
            'heat-stress' => $t('Heat stress index', 'Animals', 'The temperature-humidity index for dairy cattle.',
                [['t', 'Temperature', 31, '°C'], ['rh', 'Humidity', 60, '%']],
                function ($i) {
                    $thi = 0.8 * $i['t'] + $i['rh'] / 100 * ($i['t'] - 14.4) + 46.4;

                    return [['Index', number_format($thi, 1)], ['Level', $thi < 68 ? 'Comfortable' : ($thi < 72 ? 'Mild: milk may start to drop' : ($thi < 80 ? 'Moderate: add shade, water and air' : 'Severe: cool animals now'))]];
                }),
            'feed-runway' => $t('Feed runway', 'Animals', 'The day your feed runs out and the cash you need before then.',
                [['stock', 'Feed in store', 1000, 'kg'], ['animals', 'Animals', 500, 'head'], ['daily', 'Feed per animal per day', 0.12, 'kg'], ['lead', 'Days to get new feed', 4, 'days'], ['price', 'Feed price', 0.62, '$/kg'], ['until', 'Days until sale', 20, 'days']],
                function ($i) use ($m, $d) {
                    $use = $i['animals'] * $i['daily'];
                    $days = $d($i['stock'], $use);

                    return [['Feed lasts', number_format($days, 1).' days'], ['Order within', number_format(max(0, $days - $i['lead']), 1).' days'], ['Still to buy', number_format(max(0, $use * $i['until'] - $i['stock'])).' kg'], ['Cash needed', $m(max(0, $use * $i['until'] - $i['stock']) * $i['price'])]];
                }),
            'gestation' => $t('Birth date finder', 'Animals', 'Days to birth by species, from the mating date.',
                [['days_ago', 'Days since mating', 60, 'days']],
                fn ($i) => array_map(fn ($n, $g) => [$n, $g - $i['days_ago'] > 0 ? now()->addDays((int) round($g - $i['days_ago']))->format('j M Y') : 'Due or overdue'], ['Cow (283 days)', 'Goat (150 days)', 'Sheep (147 days)', 'Pig (114 days)', 'Rabbit (31 days)'], [283, 150, 147, 114, 31])),
            'keep-or-cull' => $t('Keep or cull', 'Animals', 'Puts a number on the hardest decision in the herd.',
                [['value', 'Sale value today', 650, '$'], ['income', 'Income expected per year', 700, '$'], ['cost', 'Cost to keep per year', 420, '$'], ['risk', 'Risk of death or failure', 10, '%'], ['later', 'Sale value in a year', 560, '$']],
                function ($i) use ($m) {
                    $keep = (1 - $i['risk'] / 100) * ($i['income'] + $i['later']) - $i['cost'];

                    return [['Keeping is worth', $m($keep)], ['Selling is worth', $m($i['value'])], ['Advice', $keep > $i['value'] ? 'Keep: '.$m($keep - $i['value']).' better.' : 'Cull: '.$m($i['value'] - $keep).' better.']];
                }),
            'power-cut' => $t('Power-cut plan', 'Energy and water', 'Backup needed to protect a brooder or cold room.',
                [['kw', 'Load to keep running', 2, 'kW'], ['hours', 'Longest power cut', 8, 'hours'], ['fuel', 'Generator use', 0.45, 'L per kWh'], ['price', 'Fuel price', 1.6, '$/L'], ['value', 'Value of stock at risk', 900, '$']],
                fn ($i) => [['Energy needed', number_format($i['kw'] * $i['hours'], 1).' kWh'], ['Generator cost per cut', $m($i['kw'] * $i['hours'] * $i['fuel'] * $i['price'])], ['Battery size', number_format($i['kw'] * $i['hours'] / 0.8, 1).' kWh at 80% depth'], ['One saved batch pays for', number_format($d($i['value'], $i['kw'] * $i['hours'] * $i['fuel'] * $i['price'])).' power cuts']]),
            'solar-pump' => $t('Solar pump sizing', 'Energy and water', 'Panel size for your borehole and daily water.',
                [['m3', 'Water per day', 20, 'm³'], ['head', 'Total head', 45, 'm'], ['sun', 'Peak sun hours', 5.5, 'hours'], ['eff', 'Pump and system efficiency', 40, '%']],
                function ($i) use ($d) {
                    $kwh = $d($i['m3'] * $i['head'] * 2.725 / 1000, $i['eff'] / 100);

                    return [['Energy per day', number_format($kwh, 2).' kWh'], ['Panels needed', number_format($d($kwh, $i['sun']) * 1.25, 2).' kWp (with 25% spare)'], ['Flow in sun hours', number_format($d($i['m3'], $i['sun']), 1).' m³/h']];
                }),
            'dam-days' => $t('Days of water left', 'Energy and water', 'How long a dam or tank lasts in the dry season.',
                [['m3', 'Usable water', 2500, 'm³'], ['surface', 'Water surface', 1500, 'm²'], ['evap', 'Evaporation', 6, 'mm/day'], ['stock', 'Livestock use', 4, 'm³/day'], ['irrigation', 'Irrigation use', 12, 'm³/day']],
                function ($i) use ($d) {
                    $evap = $i['surface'] * $i['evap'] / 1000;

                    return [['Water lasts', number_format($d($i['m3'], $evap + $i['stock'] + $i['irrigation'])).' days'], ['Lost to evaporation', number_format($evap, 1).' m³/day'], ['Without irrigation', number_format($d($i['m3'], $evap + $i['stock'])).' days']];
                }),
            'loan-check' => $t('Can the farm carry this loan', 'Money', 'Tests repayment against a bad season, not a good one.',
                [['loan', 'Loan', 5000, '$'], ['rate', 'Interest per year', 18, '%'], ['months', 'Months to repay', 12, 'months'], ['profit', 'Normal profit per month', 700, '$'], ['bad', 'Drop in a bad season', 35, '%']],
                function ($i) use ($m, $d) {
                    $r = $i['rate'] / 1200;
                    $pay = $r > 0 ? $i['loan'] * $r / (1 - pow(1 + $r, -max(1, $i['months']))) : $d($i['loan'], $i['months']);
                    $cover = $d($i['profit'] * (1 - $i['bad'] / 100), $pay);

                    return [['Monthly repayment', $m($pay)], ['Total interest', $m($pay * $i['months'] - $i['loan'])], ['Cover in a bad season', number_format($cover, 2).' times'], ['Advice', $cover >= 1.25 ? 'Affordable even in a bad season.' : ($cover >= 1 ? 'Tight. Borrow less or take longer.' : 'Do not take this loan as it stands.')]];
                }),
            'currency-shield' => $t('Local currency sale check', 'Money', 'The local price that protects you when payment comes late.',
                [['usd', 'Price wanted', 500, 'USD'], ['rate', 'Rate today', 27, 'local per USD'], ['fall', 'Expected fall per month', 4, '%'], ['days', 'Days until you are paid', 30, 'days'], ['fees', 'Transfer tax and fees', 3, '%']],
                function ($i) use ($d) {
                    $future = $i['rate'] * pow(1 + $i['fall'] / 100, $i['days'] / 30);
                    $quote = $d($i['usd'] * $future, 1 - $i['fees'] / 100);

                    return [['Quote', number_format($quote, 2).' local'], ['Same sale at today\'s rate', number_format($i['usd'] * $i['rate'], 2).' local'], ['Hidden loss if you quote today\'s rate', number_format($i['usd'] - $d($i['usd'] * $i['rate'] * (1 - $i['fees'] / 100), $future), 2).' USD']];
                }),
            'fair-piecework' => $t('Fair piece-work rate', 'Money', 'A rate per task that matches a fair day\'s pay.',
                [['day', 'Fair day wage', 6, '$'], ['done', 'Average done in a test hour', 40, 'units'], ['hours', 'Working hours', 7, 'hours'], ['bonus', 'Reward for speed', 10, '%']],
                fn ($i) => [['Pay per 100 units', $m($d($i['day'] * (1 + $i['bonus'] / 100), $i['done'] * $i['hours']) * 100)], ['Normal day target', number_format($i['done'] * $i['hours']).' units']]),
        ];
    }

    public static function run(string $key, array $input): ?array
    {
        $tool = self::all()[$key] ?? null;
        if (! $tool) {
            return null;
        }
        $values = [];
        foreach ($tool['inputs'] as [$name, , $default]) {
            $v = $input[$name] ?? $default;
            $values[$name] = is_numeric($v) ? min(1e9, max(0, (float) $v)) : (float) $default;
        }

        return array_map(fn ($r) => ['label' => $r[0], 'value' => $r[1]], $tool['run']($values));
    }
}
