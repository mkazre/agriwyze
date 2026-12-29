<?php

namespace App\Services\Build;

use App\Support\Growth;
use App\Support\Medicine;

/**
 * Farm builder. From a number of animals or hectares it works out sizes, a plan and a section
 * to scale, a bill of materials with prices, and the order of work, for every enterprise.
 */
class Builder
{
    private array $in;

    private array $facts = [];

    private array $bom = [];

    private array $steps = [];

    private array $needs = [];

    private array $checks = [];

    private array $draw = [];

    private string $type;

    private array $def;

    public static function kind(string $type): string
    {
        return match (true) {
            in_array($type, ['broilers', 'layers', 'roadrunners', 'turkeys'], true) => 'poultry',
            in_array($type, ['goats', 'sheep'], true) => 'small', in_array($type, ['pigs', 'rabbits', 'fish', 'bees', 'dairy', 'beef'], true) => $type,
            config("enterprises.types.{$type}.group") === 'Fruits' && $type !== 'strawberry' => 'orchard',
            default => 'field',
        };
    }

    /** The questions for one enterprise: [key, label, type, default, options or unit] */
    public static function questions(string $type): array
    {
        $def = config("enterprises.types.{$type}");
        $style = ['style', 'How should it be built?', 'choice', 'strong', ['strong' => 'Brick and steel sheets. Lasts 20 years', 'budget' => 'Treated poles and wire. Costs less, lasts 8 years']];
        $many = fn (string $label, int $n, string $unit) => ['heads', $label, 'number', $n, $unit];

        return match (self::kind($type)) {
            'poultry' => [$many('How many birds in one batch?', $type === 'layers' ? 300 : ($type === 'turkeys' ? 100 : 500), 'birds'), $style, ['brooder', 'Do you raise them from day-old chicks?', 'choice', 'yes', ['yes' => 'Yes, add a warm brooding area', 'no' => 'No, they come older']]],
            'small' => [$many('How many grown '.strtolower($def['name']).'?', 30, 'head'), $style, ['raised', 'What floor?', 'choice', 'raised', ['raised' => 'Raised on slats. Dry, with fewer worms and less foot rot', 'ground' => 'On the ground with bedding. Costs less']]],
            'pigs' => [$many('How many growing pigs at one time?', 50, 'pigs'), ['sows', 'How many breeding sows?', 'number', 4, 'sows'], $style],
            'rabbits' => [$many('How many breeding does?', 10, 'does'), $style],
            'dairy' => [$many('How many cows in milk?', 10, 'cows'), $style],
            'beef' => [$many('How many cattle?', 40, 'head'), ['fatten', 'What is it for?', 'choice', 'kraal', ['kraal' => 'A kraal with a crush, for grazing cattle', 'pen' => 'A feedlot to fatten them in 90 days']]],
            'fish' => [$many('How many fish do you want to grow?', 3000, 'fish'), ['pond', 'What kind of pond?', 'choice', 'earth', ['earth' => 'Dug in clay soil', 'liner' => 'Dug and lined, for sandy soil', 'air' => 'Lined with air pumps. Holds more fish, and needs power']]],
            'bees' => [$many('How many hives?', 10, 'hives')],
            'orchard' => [['hectares', 'How many hectares?', 'number', 1, 'ha'], ['kg', 'Or the harvest you want in a year', 'number', null, 'kg'], ['water', 'How will you water?', 'choice', 'drip', ['drip' => 'Drip. Uses the least water', 'rain' => 'Rain only']], ['fence', 'Add a fence?', 'choice', 'yes', ['yes' => 'Yes', 'no' => 'No, it is fenced']]],
            default => [['hectares', 'How many hectares?', 'number', $def['group'] === 'Field crops' ? 2 : 0.5, 'ha'], ['kg', 'Or the harvest you want', 'number', null, 'kg'],
                ['water', 'How will you water?', 'choice', $type === 'wheat' ? 'sprinkler' : ($def['group'] === 'Field crops' ? 'rain' : 'drip'), ['drip' => 'Drip. Uses the least water', 'sprinkler' => 'Sprinklers', 'rain' => 'Rain only']],
                ...(in_array($type, ['tomatoes', 'peppers', 'leafy_greens', 'strawberry'], true) ? [['cover', 'Under cover?', 'choice', 'open', ['open' => 'Open field', 'tunnel' => 'Plastic tunnels. Longer season, more fruit', 'shade' => 'Shade net against heat and hail']]] : []),
                ['fence', 'Add a fence?', 'choice', 'yes', ['yes' => 'Yes', 'no' => 'No, it is fenced']]],
        };
    }

    public static function rules(string $type): array
    {
        $out = ['budget' => 'nullable|numeric|between:0,100000000', 'price' => 'nullable|array', 'price.*' => 'nullable|numeric|between:0,1000000'];
        foreach (self::questions($type) as [$key, , $kind, , $o]) {
            $out[$key] = $kind === 'choice' ? 'nullable|in:'.implode(',', array_keys($o)) : ($key === 'hectares' ? 'nullable|numeric|between:0.005,500' : ($key === 'sows' ? 'nullable|integer|between:0,2000' : ($key === 'heads' ? 'nullable|integer|between:'.($type === 'fish' ? '50' : '1').',200000' : 'nullable|numeric|between:1,50000000')));
        }

        return $out;
    }

    public function make(string $type, array $input = []): array
    {
        $this->type = $type;
        $this->def = config("enterprises.types.{$type}");
        $this->in = array_filter($input, fn ($v) => $v !== null && $v !== '');
        foreach (self::questions($type) as [$key, , , $default]) {
            $this->in[$key] ??= $default;
        }
        $this->facts = $this->bom = $this->steps = $this->needs = $this->checks = $this->draw = [];
        if (! empty($this->in['kg'])) {
            $this->in['hectares'] = max(0.005, round($this->in['kg'] / $this->def['target_yield_ha'], 3));
        }
        $kind = self::kind($type);
        $this->{$kind}();

        $materials = array_sum(array_column($this->bom, 'cost'));
        $skill = ['fish' => 0.15, 'field' => 0.15, 'orchard' => 0.15, 'bees' => 0.1][$kind] ?? 0.35;
        $days = (int) max(2, ceil($materials * $skill / $this->price('labour')));
        $this->buy('Labour', 'labour', $days);
        $total = array_sum(array_column($this->bom, 'cost'));
        $spare = round($total * 0.1, 2);
        $units = isset($this->in['heads']) ? (int) $this->in['heads'] : (float) $this->in['hectares'];
        $each = $units ? ($total + $spare) / $units : 0;
        if (! empty($this->in['budget']) && $each) {
            $fits = $this->in['budget'] / $each;
            $this->checks[] = $this->in['budget'] >= $total + $spare
                ? ['good', 'This fits your budget of $'.number_format($this->in['budget']).', with $'.number_format($this->in['budget'] - $total - $spare).' left for animals, seed and feed.']
                : ['warning', 'Your budget of $'.number_format($this->in['budget']).' builds about '.(isset($this->in['heads']) ? number_format(floor($fits)).' '.$this->unit() : Medicine::n($fits).' ha').'. Start with that, and add the rest from your first profit.'];
        }

        return ['type' => $type, 'name' => $this->def['name'], 'kind' => $kind, 'input' => $this->in, 'facts' => $this->facts, 'checks' => $this->checks, 'drawings' => $this->draw, 'bom' => array_values($this->bom),
            'total' => round($total, 2), 'spare' => $spare, 'grand' => round($total + $spare, 2), 'each' => round($each, 2), 'unit' => isset($this->in['heads']) ? rtrim($this->unit(), 's') : 'hectare', 'needs' => $this->needs, 'steps' => $this->steps];
    }

    // ---- Small helpers -------------------------------------------------------------
    private function unit(): string
    {
        return ['dairy' => 'cows', 'rabbits' => 'does'][$this->type] ?? $this->def['unit'];
    }

    private function price(string $key): float
    {
        return (float) ($this->in['price'][$key] ?? config("builder.prices.{$key}.2"));
    }

    private function buy(string $group, string $key, float $qty, ?string $note = null): void
    {
        if ($qty <= 0) {
            return;
        }
        [$name, $unit] = config("builder.prices.{$key}");
        $had = $this->bom[$group.$key]['qty'] ?? 0;
        $whole = ! in_array($unit, ['m³', 'm²', 'm', '1,000', 't', 'm of row'], true);
        $qty = $whole ? ceil(round($had + $qty, 4)) : round($had + $qty, 1);
        $this->bom[$group.$key] = ['group' => $group, 'key' => $key, 'item' => $name, 'note' => $note ?? $this->bom[$group.$key]['note'] ?? null, 'qty' => $qty, 'unit' => $unit, 'price' => $this->price($key), 'cost' => round($qty * $this->price($key), 2)];
    }

    private function fact(string $label, string $value, ?string $why = null): void
    {
        $this->facts[] = ['label' => $label, 'value' => $value, 'why' => $why];
    }

    private function need(string $label, string $value): void
    {
        $this->needs[] = ['label' => $label, 'value' => $value];
    }

    private static function m(float $v): string
    {
        return Medicine::n(round($v, 2)).' m';
    }

    /** Concrete in bags and cubic metres, 1 part cement to 3 sand to 6 stone. */
    private function concrete(string $group, float $m3): void
    {
        $this->buy($group, 'cement', $m3 * 4.6);
        $this->buy($group, 'river_sand', $m3 * 0.5);
        $this->buy($group, 'stone', $m3 * 0.9);
    }

    private function bricks(float $m2): void
    {
        $this->buy('Walls', 'brick', $m2 * 0.055);
        $this->buy('Walls', 'cement', $m2 * 0.22);
        $this->buy('Walls', 'pit_sand', $m2 * 0.04);
    }

    /** Floor, footing, posts and a roof for a building, in brick or in poles. */
    private function shell(float $l, float $w, float $wall, bool $strong, int $times = 1, bool $floor = true): void
    {
        $around = 2 * ($l + $w);
        $frames = (int) ceil($l / 3) + 1;
        $slope = $w / 2 / cos(deg2rad(15)) + 0.5;
        if ($strong) {
            $this->concrete('Foundation and floor', $around * 0.4 * 0.15 * $times);
            $this->bricks($around * ($wall + 0.45) * $times);
            $this->buy('Roof', 'pole_steel', $frames * 2 * $times);
        } else {
            $this->buy('Roof', 'pole', ($frames * ($w > 6 ? 3 : 2)) * $times);
        }
        if ($floor) {
            $this->concrete('Foundation and floor', $l * $w * ($strong ? 0.075 : 0.05) * $times);
            $strong && $this->buy('Foundation and floor', 'dpc', $l * $w * 1.1 * $times);
        }
        $this->buy('Roof', 'timber', $frames * ($slope * 2 + $w) * $times);
        $this->buy('Roof', 'purlin', ceil($slope / 0.9 + 1) * 2 * ($l + 1) * $times);
        $this->buy('Roof', 'sheet', 2 * $slope * ($l + 1) * 1.1 * $times);
        $this->buy('Roof', 'ridge', ($l + 1) * $times);
        $this->buy('Roof', 'nails', max(1, $l * $w / 12) * $times);
        $strong && $this->buy('Finishing', 'paint', $around * $wall * 0.4 * $times);
    }

    /** End view of a building with a pitched roof. */
    private function endView(string $title, float $w, float $wall, float $eaves, bool $strong, float $lift = 0, string $open = 'Wire mesh and curtain', string $low = 'Solid wall'): void
    {
        $over = 0.5;
        $rise = ($w / 2 + $over) * tan(deg2rad(15));
        $top = $rise + 0.2;
        $ground = $top + $eaves + $lift;
        $d = new Drawing($w + 2 * $over + 1, $ground + 0.5, $title, 860, 300);
        $x = $over + 0.5;
        $d->rect(0, $ground, $w + 2 * $over + 1, 0.45, Drawing::SOIL, Drawing::SOIL);
        $floor = $ground - $lift;
        if ($lift > 0) {
            for ($i = 0; $i <= 3; $i++) {
                $d->rect($x + $i * ($w - 0.12) / 3, $floor, 0.12, $lift, Drawing::SOIL);
            }
        }
        $d->rect($x, $floor - 0.1, $w, 0.1, $lift ? '#c79a63' : Drawing::STEEL);
        foreach ([$x, $x + $w - 0.15] as $px) {
            $d->rect($px, $floor - $eaves, 0.15, $eaves - $wall, '#ffffff', Drawing::SOFT, 1, 'stroke-dasharray="4 3"');
            $d->rect($px, $floor - $wall, 0.15, $wall - 0.1, $strong ? '#c96f4a' : '#c79a63');
        }
        $mid = $x + $w / 2;
        $d->shape([[$x - $over, $floor - $eaves + 0.13], [$mid, $floor - $eaves - $rise], [$x + $w + $over, $floor - $eaves + 0.13], [$x + $w + $over, $floor - $eaves + 0.03], [$mid, $floor - $eaves - $rise - 0.1], [$x - $over, $floor - $eaves + 0.03]], Drawing::ROOF);
        $d->text($mid, $floor - ($wall + $eaves) / 2, $open, 13, fill: Drawing::SOFT);
        $wall > 0.25 && $d->text($mid, $floor - $wall / 2, "{$low}, ".self::m($wall).' high', 13, fill: Drawing::SOFT);
        $d->across($x, $x + $w, $ground + 0.45, self::m($w), 22);
        $d->down($x + $w + $over + 0.3, $floor - $eaves, $floor, self::m($eaves), 18);
        $lift > 0 && $d->down($x - $over - 0.2, $floor, $ground, self::m($lift), -14);
        $this->draw[] = ['title' => 'View from the end', 'svg' => $d->svg()];
    }

    private function water(float $litres, string $for): void
    {
        if ($litres > 300) {
            $tanks = (int) max(1, ceil($litres * 2 / 5000));
            $this->buy('Water', 'tank', $tanks, 'Two days of water');
            $this->buy('Water', 'tankstand', $tanks);
            $this->buy('Water', 'pvc50', 40);
        }
        $this->need('Water each day', number_format($litres).' litres '.$for);
    }

    // ---- Poultry ----------------------------------------------------------------------
    private function poultry(): void
    {
        $n = (int) $this->in['heads'];
        $strong = $this->in['style'] === 'strong';
        $layers = $this->type === 'layers';
        [$density, $perFeeder, $perDrinker] = config("builder.birds.{$this->type}");
        $houses = (int) max(1, ceil($n / $density / 540));
        $each = (int) ceil($n / $houses);
        $area = $each / $density;
        $w = $area <= 12 ? 3 : ($area <= 40 ? 5 : ($area <= 120 ? 7 : 9));
        $store = $each >= 150 ? 2.5 : 0;
        $l = max(3, ceil($area / $w * 2) / 2) + $store;
        $room = ($l - $store) * $w;
        $wall = $strong ? 0.6 : 0.4;
        $this->fact($houses > 1 ? "{$houses} houses, each" : 'House', self::m($l).' by '.self::m($w), 'Never wider than 9 m, or the air in the middle goes bad.');
        $this->fact('Floor for the birds', number_format($room * $houses).' m²', Medicine::n($density).' birds on each square metre.');
        $this->fact('Direction', 'Long sides face north and south', 'The sun then stays off the birds.');
        if ($houses > 1) {
            $this->fact('Between houses', '15 m', 'Disease and stale air do not pass across.');
        }
        $this->shell($l, $w, $wall, $strong, $houses);
        $open = 2 * ($l + $w) * (2.4 - $wall) * $houses;
        $this->buy('Walls', 'chicken_wire', $open * 1.1);
        $this->buy('Walls', 'curtain', 2 * $l * (2.4 - $wall) * $houses * 1.1);
        $this->buy('Finishing', 'door', ($store ? 2 : 1) * $houses);
        $this->buy('Finishing', 'bulb', ceil($room / 20) * $houses);
        $this->buy('Finishing', 'footbath', $houses);
        $feeders = (int) ceil($each / $perFeeder);
        $drinkers = (int) ceil($each / $perDrinker);
        $this->buy('Equipment', 'feeder', $feeders * $houses);
        $this->buy('Equipment', 'drinker', $drinkers * $houses);
        $this->buy('Equipment', 'litter', $room * $houses / 2.5, 'Spread 8 to 10 cm deep');
        if ($this->in['brooder'] === 'yes') {
            $this->buy('Equipment', 'brooder', ceil($each / 500) * $houses);
            $this->buy('Equipment', 'chick_feeder', ceil($each / 80) * $houses);
            $this->buy('Equipment', 'chick_drinker', ceil($each / 80) * $houses);
        }
        $nests = $layers ? (int) ceil($each / 5) : ($this->type === 'roadrunners' ? (int) ceil($each / 20) : 0);
        if ($nests) {
            $this->buy('Equipment', 'nest', $nests * $houses, 'One for 5 hens');
            $this->buy('Equipment', 'perch', $each * 0.18 * $houses);
            $this->fact('Nests', number_format($nests * $houses).' holes', 'One for every 5 hens, in the darkest part.');
        }
        $this->fact('Feeders and drinkers', number_format($feeders * $houses).' and '.number_format($drinkers * $houses), 'No bird walks more than 3 m to drink.');

        $d = new Drawing($l, $w, 'Floor plan'.($houses > 1 ? " of one of {$houses} houses" : ''), 860, 380);
        $d->rect(0, 0, $l, $w, Drawing::LITTER, Drawing::WALL, 5);
        if ($store) {
            $d->rect(0, 0, $store, $w, Drawing::STEEL, Drawing::WALL, 3)->label(0, 0, $store, $w, 'Feed store');
        }
        $brood = 0;
        if ($this->in['brooder'] === 'yes') {
            $brood = min(($l - $store) * 0.4, max(2, $each / 50 / $w * 1.6));
            $d->rect($l - $brood, 0.1, $brood - 0.1, $w - 0.2, Drawing::WARM, Drawing::SOFT, 1);
        }
        if ($nests) {
            $nl = min($l - $store - 0.4, $nests * 0.3 / 2);
            $d->rect($store + 0.2, 0.08, $nl, min(0.45, $w * 0.12), '#c79a63')->rect($store + 0.2, $w - 0.08 - min(0.45, $w * 0.12), $nl, min(0.45, $w * 0.12), '#c79a63');
        }
        $spots = $feeders + $drinkers;
        $rows = max(1, min((int) round($w / 1.8), $spots));
        $cols = (int) ceil($spots / $rows);
        // A wide plan would turn into dots, so at most 160 are drawn.
        for ($i = 0, $dr = 0; $i < min(160, $spots); $i++) {
            $isDrink = $dr < ($i + 1) * $drinkers / $spots;
            $dr += $isDrink ? 1 : 0;
            $d->dot($store + ($l - $store) * (intdiv($i, $rows) + 0.5) / $cols, $w * 0.14 + ($w * 0.72) * ($i % $rows + 0.5) / $rows, 4.5, $isDrink ? Drawing::WATER_D : Drawing::LEAF);
        }
        $d->line($store * 0.25, $w, $store * 0.25 + 1, $w, '#ffffff', 6);
        $d->across(0, $l, 0, self::m($l))->down(0, 0, $w, self::m($w))->north()
            ->key(array_filter(['Feeder' => Drawing::LEAF, 'Drinker' => Drawing::WATER_D, 'Warm area for chicks' => $brood ? Drawing::WARM : null, 'Nests' => $nests ? '#c79a63' : null, 'Litter' => Drawing::LITTER]));
        $this->draw[] = ['title' => 'Floor plan', 'svg' => $d->svg()];
        $this->endView('End view', $w, $wall, 2.4, $strong);

        $days = $this->def['days'];
        $age = $layers ? 300 : $days;
        $this->water((Growth::at($this->type, 'water', $age) ?? 0.25) * $n, 'when fully grown');
        $this->need('Feed', $layers ? number_format($n * 0.115).' kg a day in lay' : Medicine::n($this->eats($days) * $n / 1000).' tonnes for one batch');
        $this->need('Expect', $layers ? number_format($n * 0.88).' eggs a day at the peak' : number_format($n * 0.95 * (Growth::at($this->type, 'weight', $days) ?? 2)).' kg live weight from each batch');
        $this->need('Work', max(1, ceil($n / 2000)).' person, '.($n < 300 ? '2 hours' : 'full day').' a day');
        $this->steps = ['Choose high, dry ground, 50 m from other birds and downwind of your house.', 'Clear and level the ground 1 m wider than the house on every side.', 'Mark the corners. Check that both diagonals are the same length.', $strong ? 'Dig the footing 40 cm wide and 45 cm deep, pour 15 cm of concrete and leave it for 3 days.' : 'Set the poles 60 cm deep, 3 m apart, and check each with a level.', 'Build the low wall, then set the '.($strong ? 'steel posts' : 'boards').'.', 'Put up the roof with a 50 cm overhang, so rain stays out.', 'Pour the floor with a slope of 2 cm in each metre towards the door.', 'Fix the wire from roof to wall, then the curtains. They close from the bottom up.', 'Hang feeders and drinkers at the height of the birds\' backs.', 'Wash and disinfect, wait 7 days, then put in dry litter. Test the heat one day before chicks arrive.'];
    }

    private function eats(int $days): float
    {
        $kg = 0;
        for ($d = 0; $d < $days; $d++) {
            $kg += (Growth::at($this->type, 'feed', $d) ?? 0) / 1000;
        }

        return $kg;
    }

    // ---- Pens on both sides of a passage ---------------------------------------------------
    /** @param list<array{0: string, 1: float, 2: string}> $pens [name, width along the building, colour], all of one depth */
    private function pens(array $pens, float $depth, float $passage, float $yard, string $title): array
    {
        $top = [];
        $low = [];
        $a = $b = 0;
        foreach ($pens as $p) {
            if ($a <= $b) {
                $top[] = [$a, ...$p];
                $a += $p[1];
            } else {
                $low[] = [$b, ...$p];
                $b += $p[1];
            }
        }
        $two = $low !== [];
        $l = max($a, $b);
        $w = $two ? 2 * $depth + $passage : $depth + $passage;
        $d = new Drawing($l, $w + $yard * ($two ? 2 : 1), $title, 860, 460);
        $y0 = $yard;
        foreach ([[$top, 0, $yard, -1], [$low, $yard + $depth + $passage, $w + $yard, 1]] as [$row, , , $side]) {
            foreach ($row as [$x, $name, $wide, $colour]) {
                $y = $side < 0 ? $y0 : $y0 + $depth + $passage;
                if ($yard > 0) {
                    $yy = $side < 0 ? 0 : $y0 + $w;
                    $d->rect($x, $yy, $wide, $yard, Drawing::YARD, Drawing::SOFT, 1.2, 'stroke-dasharray="6 3"')->label($x, $yy, $wide, $yard, 'Yard');
                }
                $d->rect($x, $y, $wide, $depth, $colour, Drawing::WALL, 2.5)->label($x, $y, $wide, $depth, $name, self::m($wide).' by '.self::m($depth));
                $ty = $side < 0 ? $y + $depth - 0.18 : $y + 0.02;
                $d->rect($x + 0.15, $ty, $wide - 0.3, 0.16, '#c79a63', Drawing::SOFT, 0.8);
            }
        }
        $d->rect(0, $y0 + $depth, $l, $passage, Drawing::STEEL, Drawing::WALL, 1.5)->label(0, $y0 + $depth, $l, $passage, 'Feeding passage, '.self::m($passage));
        $d->across(0, $l, 0, self::m($l))->down(0, $y0, $y0 + $w, self::m($w))->north();
        $this->draw[] = ['title' => 'Floor plan', 'svg' => $d->key(['Feed trough' => '#c79a63', 'Passage' => Drawing::STEEL] + ($yard ? ['Open yard' => Drawing::YARD] : []))->svg()];

        return [$l, $w, $two];
    }

    private function small(): void
    {
        $n = (int) $this->in['heads'];
        $strong = $this->in['style'] === 'strong';
        $raised = $this->in['raised'] === 'raised';
        $sheep = $this->type === 'sheep';
        $young = (int) ceil($n * 1.3);
        $males = max(1, (int) ceil($n / 30));
        $space = $raised ? 0.9 : 1.1;
        $depth = 3.0;
        $perPen = 25;
        $pens = [];
        $groups = (int) ceil($n / $perPen);
        for ($i = 0; $i < $groups; $i++) {
            $pens[] = ['Females '.($groups > 1 ? $i + 1 : ''), max(2.5, round($n / $groups * $space / $depth, 1)), Drawing::LITTER];
        }
        $kids = (int) ceil($young / 50);
        for ($i = 0; $i < $kids; $i++) {
            $pens[] = [$sheep ? 'Lambs' : 'Kids', max(2, round($young / $kids * 0.45 / $depth, 1)), Drawing::WARM];
        }
        $pens[] = ['Birth pen', 2, '#f8e3ea'];
        $pens[] = ['Sick pen', 1.5, '#fbe4e2'];
        for ($i = 0; $i < min(6, $males); $i++) {
            $pens[] = [$sheep ? 'Ram' : 'Buck', 1.5, '#dfe7f5'];
        }
        $yard = 2.5;
        [$l, $w] = $this->pens($pens, $depth, 1.2, $yard, 'Floor plan with yards');
        $this->fact('House', self::m($l).' by '.self::m($w), 'Room for '.number_format($n).' females, their young and '.$males.' '.($sheep ? 'rams' : 'bucks').'.');
        $this->fact('Space for each', Medicine::n($space).' m² inside and 2 m² outside', 'Crowded animals cough and fight.');
        $this->fact('Feed trough', self::m($n * 0.4), '40 cm for each, so the weak ones eat too.');
        if ($raised) {
            $this->fact('Floor', '1 m above ground, slats with gaps of 1.5 to 2 cm', 'Droppings fall through. Dry feet mean less foot rot, and no worms picked up inside.');
        }
        $area = $l * $w;
        $this->shell($l, $w, $raised ? 0 : ($strong ? 1.0 : 0.3), $strong && ! $raised, 1, ! $raised);
        if ($raised) {
            $this->buy('Foundation and floor', 'pole', $area / 2.2, 'Legs for the floor');
            $this->concrete('Foundation and floor', $area / 2.2 * 0.03);
            $this->buy('Foundation and floor', 'timber', $area * 1.8);
            $this->buy('Foundation and floor', 'slat', $area * 11.5);
        }
        $this->buy('Walls', $strong ? 'pipe_rail' : 'board', $strong ? count($pens) * 3 * 4 + $l * 4 : (2 * ($l + $w) + count($pens) * 3) * 1.1);
        $this->buy('Finishing', 'gate', count($pens) + 1);
        $this->buy('Equipment', 'trough', $n * 0.4);
        $this->buy('Equipment', 'hayrack', $n * 0.15);
        $this->buy('Equipment', 'concrete_trough', ceil($n / 60) + 1);
        $around = 2 * ($l + 2 * $yard + $w);
        $this->buy('Yard', 'fence_mesh', $around * 1.05);
        $this->buy('Yard', 'fence_pole', $around / 2.5);
        $this->buy('Finishing', 'footbath', 1);
        $this->endView('End view', $w, $raised ? 1.1 : ($strong ? 1.0 : 0.6), 2.4, $strong && ! $raised, $raised ? 1.0 : 0, 'Open for air', 'Boards');
        $this->water($n * 6 + $young * 1.5, 'in hot weather');
        $this->need('Grazing or browse', $sheep ? '1 ha for 5 to 8 sheep in good rainfall, half that in dry areas' : '1 ha for 4 to 6 goats in good rainfall, half that in dry areas');
        $this->need('Hay for the dry season', Medicine::n($n * 1.0 * 150 / 1000).' tonnes for 5 months');
        $this->need('Expect', number_format($n * 1.3).' young a year, with good care');
        $this->steps = ['Choose a high place where water runs away, near your house, because thieves come at night.', 'Point the short end into the wind, so rain does not blow in.', $raised ? 'Set the legs 60 cm deep, 1.5 m apart, with a tin collar on each to stop rats.' : 'Raise the floor 15 cm above the ground and slope it to the yard.', $raised ? 'Lay beams, then slats with even gaps of 1.5 to 2 cm. Kids break legs in wider gaps.' : 'Build the walls to 1 m and leave the rest open for air.', 'Put up the roof 2.4 m high at the sides with a 50 cm overhang.', 'Make the feed trough on the passage side, so animals eat through the bars and cannot stand in it.', 'Hang the gates to open into the passage, and add a ramp with cross strips.', 'Fence the yards. Keep the '.($sheep ? 'ram' : 'buck').' where females cannot reach.', 'Sweep out the droppings below each week. Dry and sell them, or use them on your fields.'];
    }

    private function pigs(): void
    {
        $n = (int) $this->in['heads'];
        $sows = (int) $this->in['sows'];
        $strong = $this->in['style'] === 'strong';
        $depth = 3.0;
        $pens = [];
        $groups = (int) max(1, ceil($n / 12));
        for ($i = 0; $i < $groups; $i++) {
            $pens[] = ['Growers '.($groups > 1 ? $i + 1 : ''), max(2, round($n / $groups * 0.95 / $depth, 1)), Drawing::LITTER];
        }
        $farrow = (int) ceil($sows / 4);
        for ($i = 0; $i < $farrow; $i++) {
            $pens[] = ['Birth pen', 2.5, Drawing::WARM];
        }
        if ($sows) {
            for ($i = 0, $dry = (int) ceil($sows * 0.8 / 5); $i < $dry; $i++) {
                $pens[] = ['Sows', max(2, round(min(5, $sows) * 2 / $depth, 1)), '#f8e3ea'];
            }
            for ($i = 0; $i < ceil($sows / 20); $i++) {
                $pens[] = ['Boar', 2.7, '#dfe7f5'];
            }
        }
        $pens[] = ['Sick pen', 2, '#fbe4e2'];
        [$l, $w] = $this->pens($pens, $depth, 1.2, 0, 'Floor plan');
        $this->fact('House', self::m($l).' by '.self::m($w), number_format($n).' growing pigs'.($sows ? ", {$sows} sows and their litters" : '').'.');
        $this->fact('Pens', count($pens).' pens, '.self::m($depth).' deep', 'No more than 12 pigs in one pen, or the small ones do not eat.');
        $this->fact('Space for each', '0.75 m² to lie down, and room to dung', 'Pigs keep the bed clean when they can.');
        $this->fact('Fence', '1.5 m high, 5 m away on all sides', 'It keeps wild pigs and swine fever out.');
        $this->shell($l, $w, 1.1, $strong);
        $inner = count($pens) * $depth + $l * 2;
        $strong ? $this->bricks($inner * 1.0) : $this->buy('Walls', 'pole', $inner * 0.9);
        $this->concrete('Foundation and floor', $l * 0.6 * 0.1);
        $this->buy('Finishing', 'gate', count($pens));
        $this->buy('Finishing', 'footbath', 1);
        $this->buy('Equipment', 'trough', $n * 0.3 + $sows * 0.4);
        $this->buy('Equipment', 'nipple', ceil($n / 10) + $sows + 1);
        $this->buy('Equipment', 'farrow', $farrow);
        $this->buy('Equipment', 'heat', $farrow * 2);
        $around = 2 * ($l + 10 + $w + 10);
        $this->buy('Fence', 'fence_mesh', $around);
        $this->buy('Fence', 'fence_pole', $around / 2.5);
        $this->buy('Fence', 'gate_big', 1);
        $pit = ($n * 4 + $sows * 10) * 60 / 1000;
        $this->buy('Waste', 'dig', $pit * 1.2, 'Pit for 60 days of slurry');
        $this->buy('Waste', 'pvc110', 20);
        $this->fact('Slurry pit', number_format($pit).' m³', 'Sixty days of dung and wash water. It is good fertiliser. Keep it 30 m from any well.');
        $this->endView('End view', $w, 1.1, 2.4, $strong, 0, 'Open for air, with a curtain on the cold side');
        $this->water($n * 9 + $sows * 25 + $n * 5, 'with washing');
        $this->need('Feed', Medicine::n(($n * 2.2 + $sows * 4) * 30 / 1000).' tonnes a month');
        $this->need('Expect', number_format($n).' pigs of 90 to 105 kg every 5 to 6 months'.($sows ? ', and about '.number_format($sows * 18).' piglets a year' : ''));
        $this->steps = ['Choose ground that slopes a little, 100 m from other pigs and 30 m from water.', 'Fence it first. No pig comes in without 30 days apart from the others.', 'Mark out the house with the long sides facing north and south.', 'Pour the footing, then the floor with a fall of 3 cm in each metre towards the drain.', 'Brush the wet concrete with a broom. Pigs slip and break legs on a smooth floor.', 'Build pen walls 1 m high. Feed troughs go on the passage side.', 'Lay the drain pipe to the pit, and cover the pit with a safe lid.', 'Fit one drinker for 10 pigs, as high as their shoulder.', 'Put rails 25 cm from the wall in the birth pens, so the sow cannot lie on piglets.', 'Wash, disinfect and leave it empty for 7 days.'];
    }

    private function rabbits(): void
    {
        $does = (int) $this->in['heads'];
        $strong = $this->in['style'] === 'strong';
        $bucks = max(1, (int) ceil($does / 8));
        $grow = (int) ceil($does * 0.75);
        $cages = $does + $bucks + $grow;
        // Two rows, back to back on each side of a passage.
        $row = (int) ceil($cages / 2);
        $rowsEach = max(1, (int) ceil($row / 30));
        $along = (int) ceil($row / $rowsEach);
        $l = $along * 0.85 + 1.5;
        $w = 2 * 0.8 * $rowsEach + 1.4 * $rowsEach + 0.4;
        $this->fact('Cages', "{$cages} in all", "{$does} for does, {$bucks} for bucks and {$grow} for growing rabbits.");
        $this->fact('Shed', self::m($l).' by '.self::m($w), 'Shade and moving air. Rabbits die above 32 °C.');
        $this->fact('One cage', '80 by 80 cm, 50 cm high', 'Hung 90 cm above the ground, where dogs and snakes cannot reach.');
        $this->shell($l, $w, 0.6, $strong);
        $this->buy('Walls', 'chicken_wire', 2 * ($l + $w) * 1.8 * 1.1);
        $this->buy('Finishing', 'door', 1);
        $this->buy('Equipment', 'cage', $cages);
        $this->buy('Equipment', 'nestbox', ceil($does * 0.6));
        $this->buy('Equipment', 'cage_feeder', $cages);
        $d = new Drawing($l, $w, 'Floor plan', 860, 360);
        $d->rect(0, 0, $l, $w, '#ffffff', Drawing::WALL, 4);
        $left = ['Doe' => $does, 'Buck' => $bucks, 'Young' => $grow];
        $colour = ['Doe' => '#f8e3ea', 'Buck' => '#dfe7f5', 'Young' => Drawing::WARM];
        for ($r = 0, $c = 0; $c < $cages; $c++) {
            $kind = $c < $does ? 'Doe' : ($c < $does + $bucks ? 'Buck' : 'Young');
            $line = intdiv($c, $along);
            $y = 0.2 + ($line % 2) * (0.8 + 1.4) + intdiv($line, 2) * (2 * 0.8 + 1.4);
            if ($y + 0.8 > $w) {
                break;
            }
            $d->rect(0.75 + ($c % $along) * 0.85, $y, 0.8, 0.8, $colour[$kind], Drawing::SOFT, 1);
        }
        $d->label(0, 1.0, $l, 1.4, 'Passage, 1.4 m');
        $this->draw[] = ['title' => 'Floor plan', 'svg' => $d->across(0, $l, 0, self::m($l))->down(0, 0, $w, self::m($w))->north()->key(['Does' => '#f8e3ea', 'Bucks' => '#dfe7f5', 'Growing rabbits' => Drawing::WARM])->svg()];
        $this->endView('End view', $w, 0.6, 2.4, $strong);
        $this->water($does * 1.2 + $grow * 1.5 + $bucks * 0.3, 'or more in the heat');
        $this->need('Feed', Medicine::n($does * 0.3 + $grow * 5 * 0.12 + $bucks * 0.15).' kg of pellets a day, with hay always');
        $this->need('Expect', number_format($does * 30).' rabbits of 2.5 kg a year');
        $this->steps = ['Choose a cool place under trees, away from dogs and noise.', 'Point the long sides north and south, and plant shade on the west side.', 'Put up the shed with wire all round, so snakes and rats stay out.', 'Hang the cages 90 cm high, with 1.4 m of passage to work in.', 'Put droppings trays or worm beds below. Rabbit manure sells well.', 'Fix a bottle and feeder to each cage, and a hay rack.', 'Give a nest box 28 days after mating. The doe gives birth 3 days later.'];
    }

    // ---- Cattle ----------------------------------------------------------------------------
    private function cattleYard(): array
    {
        $n = (int) $this->in['heads'];
        $dairy = $this->type === 'dairy';
        $pen = ($this->in['fatten'] ?? '') === 'pen';
        $m2 = $dairy ? 12 : ($pen ? 12 : 8);
        $area = $n * $m2;
        $l = max(10, ceil(sqrt($area * 1.6)));
        $w = ceil($area / $l);

        return [$n, $l, max(6, $w), $m2];
    }

    private function rails(float $m): void
    {
        $this->buy('Fence and gates', 'pole', $m / 2.2);
        $this->buy('Fence and gates', 'pipe_rail', $m * 4);
    }

    private function dairy(): void
    {
        [$n, $l, $w, $m2] = $this->cattleYard();
        $strong = $this->in['style'] === 'strong';
        $stalls = (int) max(2, ceil($n / 5));
        $pl = max(6, $stalls * 1.0 + 3.5);
        $pw = 5;
        $calves = (int) ceil($n * 0.4);
        $shade = $n * 4;
        $shadeW = min($w, 6);
        $shadeL = min($l, $shade / $shadeW);
        $this->fact('Resting yard', self::m($l).' by '.self::m($w), "{$m2} m² for each cow, a part of it under a roof.");
        $this->fact('Milking shed', self::m($pl).' by '.self::m($pw), "{$stalls} cows at a time, with a milk room that locks and washes.");
        $this->fact('Calf pens', "{$calves}, each 1.2 by 1.5 m", 'Calves alone for 8 weeks catch far fewer diseases.');
        $this->fact('Feed trough', self::m($n * 0.7), '70 cm for each cow, so shy cows eat too.');
        $this->shell($pl, $pw, 1.4, $strong);
        $this->buy('Roof', 'pole', ceil($shade / 9) * 1.5, 'For the shade roof');
        $this->buy('Roof', 'sheet', $shade * 1.1);
        $this->buy('Roof', 'timber', $shade * 0.6);
        $this->buy('Roof', 'purlin', $shade * 1.2);
        $this->concrete('Foundation and floor', $n * 0.7 * 2.5 * 0.1 + $shade * 0.08);
        $this->rails(2 * ($l + $w) + $calves * 2);
        $this->buy('Fence and gates', 'gate_big', 3);
        $this->buy('Fence and gates', 'gate', $calves + 1);
        $this->buy('Equipment', 'trough', $n * 0.7);
        $this->buy('Equipment', 'concrete_trough', ceil($n * 80 / 800) + 1);
        $this->buy('Finishing', 'door', 2);
        $this->buy('Finishing', 'bulb', 4);
        $total = $l + 2 + max($pl, 7);
        $d = new Drawing($total, max($w, $pw + 6), 'Yard plan', 860, 440);
        $d->rect(0, 0, $l, $w, Drawing::YARD, Drawing::WALL, 3)->label(0, $w * 0.6, $l, $w * 0.3, 'Resting yard', self::m($l).' by '.self::m($w));
        $d->rect(0, 0, $shadeL, $shadeW, Drawing::LITTER, Drawing::SOFT, 1.5, 'stroke-dasharray="6 3"')->label(0, 0.3, $shadeL, $shadeW, 'Shade roof with bedding');
        $d->rect($l - 0.6, 0.5, 0.6, min($w - 1, $n * 0.7), '#c79a63')->dot($l * 0.5, $w - 0.8, 9, Drawing::WATER_D);
        $x = $l + 2;
        $d->rect($x, 0, $pl, $pw, '#ffffff', Drawing::WALL, 3)->label($x, 0, $pl - 2.5, $pw, 'Milking shed', "{$stalls} cows")->rect($x + $pl - 2.5, 0, 2.5, $pw, Drawing::STEEL, Drawing::WALL, 2)->label($x + $pl - 2.5, 0, 2.5, $pw, 'Milk room');
        $show = min($calves, (int) floor(max($pl, 7) / 1.2) * 2);
        for ($i = 0; $i < $show; $i++) {
            $d->rect($x + ($i % (int) floor(max($pl, 7) / 1.2)) * 1.2, $pw + 1.5 + intdiv($i, (int) floor(max($pl, 7) / 1.2)) * 1.6, 1.2, 1.5, Drawing::WARM, Drawing::SOFT, 1);
        }
        $this->draw[] = ['title' => 'Yard plan', 'svg' => $d->across(0, $l, 0, self::m($l))->down(0, 0, $w, self::m($w))->north()->key(['Feed trough' => '#c79a63', 'Water' => Drawing::WATER_D, 'Calf pens' => Drawing::WARM, 'Shade' => Drawing::LITTER])->svg()];
        $this->endView('Milking shed from the end', $pw, 1.4, 2.6, $strong, 0, 'Open for air');
        $this->water($n * 90 + $calves * 10, 'with cleaning');
        $this->need('Fodder', Medicine::n($n * 12 * 365 / 1000).' tonnes of dry feed a year, or about '.Medicine::n($n * 0.4).' ha of watered Napier and maize for silage');
        $this->need('Expect', number_format($n * 12).' litres a day at 12 litres a cow');
        $this->steps = ['Choose high ground with a slope of 2 to 4 cm in each metre, so it drains.', 'Bring water and a road first. The milk lorry must be able to turn.', 'Mark the yard and the shed so that cows walk one way: yard, milking, feed.', 'Pour the milking floor with a rough finish and a drain.', 'Build the milk room with a door that closes well, screens and hot water.', 'Set poles 3 m apart, 80 cm deep, with four rails.', 'Put the shade roof 3 m high, so air can move.', 'Set calf pens where the morning sun reaches and the wind does not.', 'Milk the first week with your vet or dairy officer beside you.'];
    }

    private function beef(): void
    {
        [$n, $l, $w, $m2] = $this->cattleYard();
        $pen = $this->in['fatten'] === 'pen';
        $crush = 9;
        $this->fact($pen ? 'Fattening pens' : 'Kraal', self::m($l).' by '.self::m($w), "{$m2} m² for each animal.");
        $this->fact('Crush', self::m($crush).' long and 70 cm wide', 'Holds 6 grown cattle for dipping, vaccines and weighing.');
        $this->fact('Feed trough', self::m($n * ($pen ? 0.5 : 0.3)), $pen ? 'Half a metre for each.' : 'For licks and hay in the dry season.');
        $this->rails(2 * ($l + $w) + $w + 2 * $crush + 12);
        $this->buy('Fence and gates', 'gate_big', $pen ? 4 : 3);
        $this->concrete('Foundation and floor', $crush * 1.2 * 0.1 + $n * ($pen ? 0.5 * 2 : 0.1) * 0.1);
        $this->buy('Equipment', 'trough', $n * ($pen ? 0.5 : 0.3));
        $this->buy('Equipment', 'concrete_trough', ceil($n * 45 / 1000) + 1);
        $shade = $n * ($pen ? 3 : 1.5);
        $this->buy('Shade', 'pole', $shade / 7);
        $this->buy('Shade', 'shadenet', $shade * 1.1);
        $d = new Drawing($l + $crush + 3, $w, $pen ? 'Feedlot plan' : 'Kraal plan', 860, 440);
        $half = $l * ($pen ? 0.5 : 0.68);
        $d->rect(0, 0, $half, $w, Drawing::YARD, Drawing::WALL, 3)->label(0, $w * 0.55, $half, $w * 0.35, $pen ? 'Pen 1' : 'Main kraal')
            ->rect($half, 0, $l - $half, $w, $pen ? Drawing::YARD : Drawing::WARM, Drawing::WALL, 3)->label($half, $w * 0.55, $l - $half, $w * 0.35, $pen ? 'Pen 2' : 'Calves');
        $d->rect($l * 0.05, $w * 0.12, $half * 0.6, $w * 0.3, Drawing::LITTER, Drawing::SOFT, 1.2, 'stroke-dasharray="6 3"')->label($l * 0.05, $w * 0.12, $half * 0.6, $w * 0.3, 'Shade');
        $d->rect(0.3, 0.1, min($l - 0.6, $n * ($pen ? 0.5 : 0.3)), 0.6, '#c79a63')->dot($half, $w * 0.5, 9, Drawing::WATER_D);
        $mid = $w * 0.75;
        $d->shape([[$l, $mid - 2.4], [$l + 2.5, $mid - 0.5], [$l + 2.5, $mid + 0.5], [$l, min($w, $mid + 2.4)]], Drawing::STEEL)->rect($l + 2.5, $mid - 0.5, $crush, 1, Drawing::LIME, Drawing::WALL, 2)->text($l + 2.5 + $crush / 2, $mid - 0.9, 'Crush, 9 m', 13);
        $this->draw[] = ['title' => 'Plan', 'svg' => $d->across(0, $l, 0, self::m($l))->down(0, 0, $w, self::m($w))->north()->key(['Feed trough' => '#c79a63', 'Water' => Drawing::WATER_D, 'Crush' => Drawing::LIME, 'Shade' => Drawing::LITTER])->svg()];
        $s = new Drawing(4.6, 2.6, 'Crush from the end', 860, 300);
        $s->rect(0, 2.1, 4.6, 0.4, Drawing::SOIL, Drawing::SOIL)->rect(1.8, 2.0, 1.1, 0.1, Drawing::STEEL);
        foreach ([1.8, 2.75] as $x) {
            $s->rect($x, 0.4, 0.15, 1.6, '#c79a63');
            foreach ([0.5, 0.85, 1.2, 1.55] as $y) {
                $s->rect($x - 0.03, $y, 0.21, 0.09, Drawing::SOFT, Drawing::SOFT, 1);
            }
        }
        $this->draw[] = ['title' => 'Crush', 'svg' => $s->across(1.95, 2.75, 0.4, '0.7 m')->down(3.2, 0.4, 2.0, '1.6 m', 18)->svg()];
        $this->water($n * 45, 'in hot weather');
        $this->need($pen ? 'Feed' : 'Grazing', $pen ? Medicine::n($n * 10 * 90 / 1000).' tonnes of pen-fattening mix for 90 days' : number_format($n * 4).' ha in good rainfall, and '.number_format($n * 10).' ha in dry areas');
        $this->need('Expect', $pen ? 'About '.number_format($n * 1.1 * 90).' kg of gain in 90 days' : 'About '.number_format($n * 0.45 * 0.7).' calves a year');
        $this->steps = ['Choose hard, high ground with a slope, near water.', 'Mark the yard so cattle move towards light and up the slope into the crush.', 'Set corner poles 1 m deep in concrete, the others 80 cm deep and 2.2 m apart.', 'Fix rails on the inside of the poles, so cattle do not push them off.', 'Pour a rough concrete strip in the crush. Cattle must not slip.', 'Build a funnel into the crush with solid sides. Cattle do not see out, and walk in.', 'Put water and feed at opposite ends, so the ground does not turn to mud.', 'Walk your cattle through with some feed before the first dipping.'];
    }

    // ---- Fish and bees ------------------------------------------------------------------------
    private function fish(): void
    {
        $n = (int) $this->in['heads'];
        $kind = $this->in['pond'];
        $density = $kind === 'air' ? 8 : 3;
        $lined = $kind !== 'earth';
        $water = $n / $density;
        // Small ponds are easier to harvest one by one: 300 m² at most for a beginner, 1,000 m² on a big farm.
        $largest = $water <= 1500 ? 300 : 1000;
        $ponds = (int) max(1, ceil($water / $largest));
        $a = $water / $ponds;
        $w = max(4, round(sqrt($a / 2) * 2) / 2);
        $l = ceil($a / $w * 2) / 2;
        $deep = 1.3;
        $shallow = $a < 60 ? 0.8 : 0.7;
        $free = 0.4;
        $slope = $lined ? 1 : ($a < 60 ? 1.5 : 2);
        $avg = ($deep + $shallow) / 2;
        $side = $slope * $avg;
        $bl = max(1, $l - 2 * $side);
        $bw = max(1, $w - 2 * $side);
        $vol = $avg / 3 * ($l * $w + $bl * $bw + sqrt($l * $w * $bl * $bw));
        $digEach = $vol * 0.65; // the soil dug from the middle builds the walls
        $top = 1.0;
        $ol = $l + 2 * $slope * $free + 2 * $top;
        $ow = $w + 2 * $slope * $free + 2 * $top;
        $this->fact($ponds > 1 ? "{$ponds} ponds, each" : 'Pond', self::m($l).' by '.self::m($w).' of water', "{$density} fish on each square metre".($kind === 'air' ? ', with air pumps.' : '. That needs no pump.'));
        $this->fact('Depth', self::m($shallow).' sloping down to '.self::m($deep), 'Shallow enough for sun to make green water, deep enough to stay cool.');
        $this->fact('Water to fill', number_format($vol * $ponds).' m³ ('.number_format($vol * $ponds * 1000).' litres)', null);
        $this->fact('Walls', 'Sloping '.($slope == 1 ? '1 to 1' : Medicine::n($slope).' across for 1 up').', '.self::m($free).' above the water, 1 m wide on top', 'So that they do not slip, and you can walk on them.');
        $lossMm = $lined ? 6 : 11;
        $this->buy('Digging', 'dig', $digEach * $ponds);
        if ($lined) {
            $this->buy('Pond', 'liner', ($l + 2 * $slope * $free + 2 * $avg + 1.5) * ($w + 2 * $slope * $free + 2 * $avg + 1.5) * 1.05 * $ponds);
        }
        $this->buy('Water', 'pvc110', (14 + $ow) * $ponds, 'Outlet through the wall, and overflow');
        $this->buy('Water', 'pvc50', 25 + ($ponds - 1) * $ow);
        $this->buy('Water', 'screen', $ponds);
        $this->concrete('Pond', 0.35 * $ponds);
        $this->buy('Protection', 'net_bird', $l * $w * 1.2 * $ponds);
        $gridCols = (int) max(1, ceil(sqrt($ponds * $ol / $ow / 1.5)));
        $gridCols = min($ponds, max(1, (int) round(sqrt($ponds * 1.2 * $ow / $ol)) ?: 1));
        $gridRows = (int) ceil($ponds / $gridCols);
        $siteL = $gridCols * $ol + 4;
        $siteW = $gridRows * $ow + 4;
        $around = 2 * ($siteL + $siteW);
        $this->buy('Protection', 'fence_mesh', $around);
        $this->buy('Protection', 'fence_pole', $around / 2.5);
        $this->buy('Protection', 'gate', 1);
        $kind === 'air' && $this->buy('Equipment', 'aerator', max($ponds, ceil($n / 4000)));
        $this->buy('Equipment', 'harvest_net', max(1, ceil($w / 12)));
        $daily = $l * $w * $ponds * $lossMm;
        if ($daily > 5000) {
            $this->buy('Water', 'pump', ceil($daily / 60000));
        }
        $this->fact('Land', number_format($siteL).' by '.number_format($siteW).' m, with the fence', null);

        $showCols = min($gridCols, 4);
        $showRows = min($gridRows, 3);
        $d = new Drawing($showCols * $ol, $showRows * $ow + 1.5, 'Plan from above'.($showCols * $showRows < $ponds ? ', showing '.($showCols * $showRows)." of {$ponds} ponds" : ''), 860, 480);
        for ($i = 0; $i < min($ponds, $showCols * $showRows); $i++) {
            $x = ($i % $showCols) * $ol;
            $y = intdiv($i, $showCols) * $ow + 1.5;
            $o = $top + $slope * $free;
            $d->rect($x, $y, $ol, $ow, Drawing::SOIL, Drawing::SOFT, 1)->rect($x + $o, $y + $o, $l, $w, Drawing::WATER, Drawing::WATER_D, 2);
            if ($l > 2 * $side + 1 && $w > 2 * $side + 1) {
                $d->rect($x + $o + $side, $y + $o + $side, $bl, $bw, '#a3cfe2', Drawing::WATER_D, 1, 'stroke-dasharray="5 4"');
            }
            $d->label($x + $o, $y + $o, $l, $w, $ponds > 1 ? 'Pond '.($i + 1) : 'Pond', number_format(ceil($n / $ponds)).' fish');
            $d->line($x + $o * 0.5, $y - 0.2, $x + $o * 0.5 + 0.01, $y + $o + 0.6, Drawing::WATER_D, 5)->line($x + $ol - $o - 0.6, $y + $ow - $o * 0.5, $x + $ol, $y + $ow - $o * 0.5, '#e58a3c', 5);
        }
        $d->rect(0, 0.4, $showCols * $ol, 0.6, Drawing::WATER, Drawing::WATER_D, 1)->label(0, 0.2, $showCols * $ol, 1, 'Water in');
        $d->across($top + $slope * $free, $top + $slope * $free + $l, 0.4, self::m($l))->down(0, 1.5 + $top + $slope * $free, 1.5 + $top + $slope * $free + $w, self::m($w));
        $this->draw[] = ['title' => 'Plan', 'svg' => $d->key(['Water' => Drawing::WATER, 'Pond floor' => '#a3cfe2', 'Wall you can walk on' => Drawing::SOIL, 'Outlet' => '#e58a3c'])->svg()];

        // Cut through the length of the pond, stretched upwards so that the depth can be read.
        $z = max(1, min(5, $ol / 9));
        $H = ($deep + $free + 0.7) * $z;
        $s = new Drawing($ol, $H, 'Cut through the middle (height drawn '.($z > 1.05 ? Medicine::n($z).' times larger)' : 'to scale)'), 860, 300);
        $y = fn (float $m) => ($m + 0.15) * $z;
        $o = $top + $slope * $free;
        $s->shape([[0, $H], [0, $y(0)], [$top, $y(0)], [$o, $y($free)], [$o + $slope * $shallow, $y($free + $shallow)], [$o + $l - $slope * $deep, $y($free + $deep)], [$o + $l, $y($free)], [$o + $l + $slope * $free, $y(0)], [$ol, $y(0)], [$ol, $H]], Drawing::SOIL, Drawing::SOFT);
        $s->shape([[$o, $y($free)], [$o + $slope * $shallow, $y($free + $shallow)], [$o + $l - $slope * $deep, $y($free + $deep)], [$o + $l, $y($free)]], Drawing::WATER, $lined ? Drawing::INK : Drawing::WATER_D, $lined ? 4 : 1.5);
        $s->line($o + $l - $slope * $deep - 0.2, $y($free + $deep), $ol, $y($free + $deep) + 0.12 * $z, '#e58a3c', 6);
        $s->text($o + $l / 2, $y($free + $shallow * 0.55), 'Water', 14, fill: Drawing::WATER_D)->down($o + $slope * $shallow + $l * 0.04, $y($free), $y($free + $shallow), self::m($shallow), 14)->down($o + $l - $slope * $deep - $l * 0.02, $y($free), $y($free + $deep), self::m($deep), -8);
        $this->draw[] = ['title' => 'Cut through the pond', 'svg' => $s->key(['Water' => Drawing::WATER, 'Packed clay soil' => Drawing::SOIL, 'Outlet pipe' => '#e58a3c'] + ($lined ? ['Liner' => Drawing::INK] : []))->svg()];

        $this->need('Water to top up', number_format($daily).' litres a day for sun and seepage');
        $kg = $n * 0.85 * 0.4;
        $this->need('Feed', Medicine::n($kg * 1.6 / 1000).' tonnes for one crop of fish');
        $this->need('Expect', number_format($kg).' kg of fish after 6 to 7 months');
        $this->need('Fingerlings', number_format($n).', of 5 to 10 g');
        $this->checks[] = $lined ? ['info', 'Lay the liner on 5 cm of sand, with no stones or roots below.'] : ['warning', 'Test the soil first. Dig a hole 1 m deep and fill it with water in the evening. If more than a hand\'s depth is gone by morning after the second filling, choose the lined pond.'];
        $this->checks[] = ['info', 'A pond needs a permit for water use in many districts. Ask your river or catchment council before you dig.'];
        $this->steps = ['Choose open, sunny ground with a gentle slope below your water, away from places that flood.', 'Mark the pond with pegs and string. Take away grass and top soil, and keep the top soil.', 'Dig from the middle. Build the walls in layers of 20 cm, wet each one and pack it hard.', 'Cut the wall slopes and check them with a template of wood.', 'Lay the outlet pipe at the deepest point before you close the wall, with a concrete collar against leaks.', 'Put the inlet at the shallow end, 20 cm above the water, with a screen that keeps wild fish out.', $lined ? 'Lay sand, then the liner, and bury its edge 30 cm deep on top of the wall.' : 'Pack the floor. Lime it if the soil is acid.', 'Plant short grass on the walls. No trees: roots make leaks.', 'Fill slowly over a few days. Wait 7 days until the water is light green.', 'Put the net and fence up. Then float the bags for 15 minutes and let the fish swim out.'];
    }

    private function bees(): void
    {
        $n = (int) $this->in['heads'];
        $cols = (int) max(1, ceil(sqrt($n * 1.5)));
        $rows = (int) ceil($n / $cols);
        $l = $cols * 3 + 4;
        $w = $rows * 4 + 4;
        $this->fact('Apiary', self::m($l).' by '.self::m($w), 'Hives 3 m apart in a row, with 4 m between rows.');
        $this->fact('Distance', '300 m from houses, roads and kraals', 'African bees defend their home.');
        $this->fact('Doors', 'Hive doors face east, away from your path', 'Morning sun sends bees out early.');
        $this->buy('Hives', 'hive', $n);
        $this->buy('Hives', 'stand', $n, 'Ants cannot cross the grease');
        $this->buy('Equipment', 'bee_suit', max(1, ceil($n / 20)) + 1);
        $this->buy('Water', 'concrete_trough', 1, 'With floating sticks, so bees do not drown');
        $around = 2 * ($l + $w);
        $this->buy('Fence', 'fence_wire', $around * 4);
        $this->buy('Fence', 'fence_pole', $around / 3);
        $this->buy('Fence', 'gate', 1);
        $this->buy('Fence', 'windbreak', $around / 1.5, 'Flowering hedge, such as rosemary or Tephrosia');
        $d = new Drawing($l, $w, 'Apiary plan', 860, 440);
        $d->rect(0, 0, $l, $w, Drawing::YARD, Drawing::LEAF, 4, 'stroke-dasharray="10 5"');
        for ($i = 0; $i < min(200, $n); $i++) {
            $x = 2 + ($i % $cols) * 3 + 0.9;
            $y = 2 + intdiv($i, $cols) * 4 + 1;
            $d->rect($x, $y, 1.2, 0.6, '#f5c84c', Drawing::INK, 1.2)->line($x + 1.2, $y + 0.3, $x + 1.7, $y + 0.3, '#e58a3c', 2);
        }
        $d->dot(1, $w - 1, 9, Drawing::WATER_D);
        $this->draw[] = ['title' => 'Plan', 'svg' => $d->across(0, $l, 0, self::m($l))->down(0, 0, $w, self::m($w))->north()->key(['Hive' => '#f5c84c', 'Bees fly out' => '#e58a3c', 'Water' => Drawing::WATER_D, 'Flowering hedge' => Drawing::LEAF])->svg()];
        $this->need('Forage', 'Flowers, msasa or gum trees within 3 km. No more than '.number_format(max(20, $n)).' hives in one place if forage is poor');
        $this->need('Expect', number_format($n * 0.7 * 15).' kg of honey a year when most hives are full');
        $this->steps = ['Choose a quiet place with shade at midday, near water and flowers.', 'Clear the grass under the hives, so ants and fire stay away.', 'Set the stands 1 m high, with grease or oil in cups on the legs.', 'Rub the inside of each hive with beeswax or lemon grass. Bees move in between August and November.', 'Plant the hedge and fence the place. Put up a sign.', 'Visit every two weeks, late in the afternoon, and never alone.'];
    }

    // ---- Fields and orchards ---------------------------------------------------------------------
    /** @return array{0: float, 1: float, 2: float} length, width and square metres of a plot twice as long as wide */
    private function plot(): array
    {
        $ha = (float) $this->in['hectares'];
        $area = $ha * 10000;
        $w = max(3, round(sqrt($area / 2)));

        return [round($area / $w, 1), $w, $area];
    }

    private function fence(float $l, float $w): void
    {
        if ($this->in['fence'] !== 'yes') {
            return;
        }
        $around = 2 * ($l + $w) + 8;
        $this->buy('Fence', 'fence_mesh', $around);
        $this->buy('Fence', 'fence_wire', $around * 2);
        $this->buy('Fence', 'fence_pole', $around / 3);
        $this->buy('Fence', 'gate_big', 1);
        $this->fact('Fence', number_format($around).' m', 'One goat can eat a month of work in a night.');
    }

    private function irrigation(float $area, float $l, float $w, float $row): float
    {
        $how = $this->in['water'];
        if ($how === 'rain') {
            $this->need('Water', 'Rain only. Plan for one dry spell of 3 weeks: mulch, and catch water between the rows');

            return 0;
        }
        $mm = $how === 'drip' ? 6 : 8;
        $daily = $area * $mm;
        if ($how === 'drip') {
            $this->buy('Water', 'drip', $area / max(0.6, $row) * 1.05);
        } else {
            $this->buy('Water', 'sprinkler', $area / 144, 'One every 12 m');
        }
        $this->buy('Water', 'mainline', $w + $l / 2 + 30);
        $this->buy('Water', 'fittings', ceil($area / 5000));
        $hours = 6;
        $flow = $daily / $hours / 1000;
        $this->buy('Water', 'pump', max(1, ceil($flow / 12)));
        $tanks = (int) min(20, max(1, ceil($daily * 0.25 / 5000)));
        $this->buy('Water', 'tank', $tanks);
        $this->buy('Water', 'tankstand', $tanks);
        $this->need('Water on the hottest days', number_format($daily).' litres, or '.Medicine::n($flow).' m³ an hour for 6 hours');
        $this->checks[] = ['info', 'Test your borehole or river first: it must give '.Medicine::n(max(0.1, $flow)).' m³ an hour. If it gives less, plant a smaller piece.'];

        return $daily;
    }

    private function field(): void
    {
        [$l, $w, $area] = $this->plot();
        $row = $this->def['row_cm'] / 100;
        $gap = $this->def['plant_cm'] / 100;
        $plants = $area / $row / $gap * 0.92;
        $ha = $area / 10000;
        $kg = $ha * $this->def['target_yield_ha'];
        $cover = $this->in['cover'] ?? 'open';
        if ($cover === 'tunnel') {
            $kg *= 2;
        }
        $rows = (int) floor($w / $row);
        $this->fact('Field', number_format($l).' by '.number_format($w).' m', Medicine::n($ha).' ha.');
        $this->fact('Rows', number_format($rows).' rows, '.self::m($row).' apart', 'Rows run along the slope, never down it, so soil and water stay.');
        $this->fact('Plants', number_format($plants), 'One every '.round($gap * 100).' cm in the row.');
        if (in_array($this->type, config('builder.by_seedling'), true)) {
            $this->buy('Planting', 'seedling', $plants * 1.1 / 1000);
            $this->fact('Seedlings', number_format($plants * 1.1), 'One in ten extra, to fill gaps in the first 10 days.');
        } elseif ($this->type === 'strawberry') {
            $this->buy('Planting', 'plantlet', $plants * 1.05);
        } elseif ($this->type === 'potatoes') {
            $this->buy('Planting', 'seed_potato', config('builder.seed.potatoes') * $ha / 30);
        } else {
            $this->buy('Planting', 'seed', (config("builder.seed.{$this->type}") ?? 20) * $ha);
        }
        $basal = Medicine::work('basal', $this->type, ['hectares' => $ha]);
        $basal && $this->need('Planting fertiliser', rtrim(str_replace('For '.Medicine::n($ha).' ha: ', '', $basal['total']), '.').' of '.$basal['note']);
        $this->def['group'] !== 'Field crops' && $this->buy('Planting', 'compost', $ha * 10);
        $this->type === 'tomatoes' && $this->buy('Planting', 'trellis', $area / $row);
        if ($cover === 'tunnel') {
            $houses = (int) max(1, round($area / 240));
            $this->buy('Cover', 'tunnel', $houses * 240);
            $this->fact('Tunnels', "{$houses}, each 8 by 30 m", 'Long sides north to south, so all plants get sun. Leave 3 m between them.');
        } elseif ($cover === 'shade') {
            $this->buy('Cover', 'shadenet', $area * 1.08);
            $this->buy('Cover', 'pole', $area / 25);
        }
        $daily = $this->irrigation($area, $l, $w, $row);
        $this->fence($l, $w);

        $d = new Drawing($l + ($daily ? $l * 0.12 : 0), $w, 'Field plan', 860, 460);
        $x0 = $daily ? $l * 0.12 : 0;
        $d->rect($x0, 0, $l, $w, '#efe3cb', $this->in['fence'] === 'yes' ? Drawing::LEAF : Drawing::SOFT, 3);
        $lines = min(26, $rows);
        $road = max(3, $l * 0.03);
        for ($i = 0; $i < $lines; $i++) {
            $y = $w * ($i + 0.5) / $lines;
            foreach ([[$x0 + $l * 0.01, $x0 + $l / 2 - $road / 2], [$x0 + $l / 2 + $road / 2, $x0 + $l * 0.99]] as [$a, $b]) {
                $d->line($a, $y, $b, $y, Drawing::LEAF, max(2, min(7, $d->px($w) / $lines * 0.42)));
            }
        }
        $d->rect($x0 + $l / 2 - $road / 2, 0, $road, $w, '#ffffff', Drawing::SOFT, 0.8)->label($x0 + $l / 2 - $l * 0.12, $w * 0.42, $l * 0.24, $w * 0.16, 'Path for picking', self::m($road));
        if ($daily) {
            $d->rect(0, $w * 0.4, $l * 0.07, $l * 0.07, Drawing::WATER, Drawing::WATER_D, 2)->text($l * 0.035, $w * 0.4, 'Tank', 12, dy: -8)
                ->line($l * 0.07, $w * 0.4 + $l * 0.035, $x0, $w * 0.4 + $l * 0.035, Drawing::WATER_D, 4)->line($x0, $w * 0.01, $x0, $w * 0.99, Drawing::WATER_D, 5);
        }
        $this->draw[] = ['title' => 'Plan', 'svg' => $d->across($x0, $x0 + $l, 0, number_format($l).' m')->down($x0 + $l, 0, $w, number_format($w).' m', 24)->north()->key(array_filter(['Rows (some are left out)' => Drawing::LEAF, 'Water pipe' => $daily ? Drawing::WATER_D : null, 'Path' => '#ffffff']))->svg()];
        $this->spacing($row, $gap);
        $this->need('Expect', number_format($kg).' kg at a good yield'.($this->def['days'] ? ', from about day '.$this->def['days'] : ''));
        $this->need('Work', number_format(max(1, $ha * ($this->def['group'] === 'Field crops' ? 1 : 6))).' people in busy weeks');
        $this->steps = ['Take a soil sample 4 weeks before planting, and lime if the pH is below 5.5.', 'Mark the rows along the slope. Leave a path every 30 to 50 m to carry out the harvest.', 'Fence it before anything is green.', $daily ? 'Put the tank on the highest corner, lay the main pipe, then flush it before you connect the lines.' : 'Dig ridges or basins to hold rain where the roots are.', $cover === 'tunnel' ? 'Put up the tunnel frames on a still morning, and pull the plastic tight.' : 'Work in the compost and planting fertiliser, 5 cm below the seed.', $daily ? 'Water the day before planting, so the soil is wet to a hand\'s depth.' : 'Plant within 3 days of the first good rain of 25 mm or more.', 'Plant at the depth of two fingers for big seed, one for small seed.', 'Count the plants after 10 days and fill the gaps the same week.', 'Hang the treatment programme in the shed, and tick it on your phone.'];
    }

    private function orchard(): void
    {
        [$l, $w, $area] = $this->plot();
        $row = $this->def['row_cm'] / 100;
        $gap = $this->def['plant_cm'] / 100;
        $cols = (int) max(1, floor($l / $gap));
        $rows = (int) max(1, floor($w / $row));
        $trees = $cols * $rows;
        $ha = $area / 10000;
        $wired = in_array($this->type, ['apples', 'blueberry'], true);
        $this->fact('Orchard', number_format($l).' by '.number_format($w).' m', Medicine::n($ha).' ha.');
        $this->fact('Plants', number_format($trees), self::m($row).' between rows and '.self::m($gap).' in the row.');
        $this->fact('Holes', $this->type === 'blueberry' ? 'Ridges 40 cm high with pine bark' : '60 by 60 by 60 cm', 'Dug 4 weeks early, and filled with top soil and compost.');
        $this->buy('Planting', $this->type === 'blueberry' || $this->type === 'banana' ? 'tree' : 'tree', $trees * 1.05);
        $this->buy('Planting', 'dig', $trees * ($this->type === 'blueberry' ? 0.05 : 0.216));
        $this->buy('Planting', 'compost', $trees * ($this->type === 'blueberry' ? 0.004 : 0.02));
        $this->buy('Planting', 'mulch', $trees * ($gap < 1 ? 0.004 : 0.015));
        $wired && $this->buy('Planting', 'trellis_wire', $rows * $l);
        $this->buy('Fence', 'windbreak', $w / 1.5 + $l / 3, 'On the side the wind comes from');
        $daily = $this->irrigation($area * ($gap < 1 ? 1 : 0.6), $l, $w, $row);
        $this->fence($l, $w);
        $d = new Drawing($l, $w, 'Orchard plan', 860, 460);
        $d->rect(0, 0, $l, $w, Drawing::YARD, $this->in['fence'] === 'yes' ? Drawing::LEAF : Drawing::SOFT, 3);
        $sc = min($cols, 34);
        $sr = min($rows, 18);
        $r = max(2.5, min(13, $d->px($l) / $sc * 0.36, $d->px($w) / $sr * 0.36));
        for ($i = 0; $i < $sr; $i++) {
            $y = $w * ($i + 0.5) / $sr;
            $daily && $d->line(0, $y, $l, $y, Drawing::WATER_D, 1);
            for ($j = 0; $j < $sc; $j++) {
                $d->dot($l * ($j + 0.5) / $sc, $y, $r, '#5fa57f', Drawing::LEAF);
            }
        }
        $this->draw[] = ['title' => 'Plan', 'svg' => $d->across(0, $l, 0, number_format($l).' m')->down(0, 0, $w, number_format($w).' m')->north()->key(array_filter([($sc < $cols || $sr < $rows ? 'Trees (some are left out)' : 'Trees') => '#5fa57f', 'Drip line' => $daily ? Drawing::WATER_D : null]))->svg()];
        $this->spacing($row, $gap);
        $years = ['strawberry' => 1, 'banana' => 1.5, 'blueberry' => 2, 'apples' => 3, 'mango' => 4, 'citrus' => 4, 'avocado' => 4, 'macadamia' => 5][$this->type] ?? 4;
        $this->need('First harvest', 'After about '.Medicine::n($years).' years');
        $this->need('Expect', number_format($ha * $this->def['target_yield_ha']).' kg a year when fully grown');
        $this->need('Until then', $gap > 1.5 ? 'Grow beans or vegetables between the rows in the first years, to earn while you wait' : 'Keep the rows covered with mulch, and pick off the first flowers');
        $this->steps = ['Dig a test hole 1 m deep. If water stands in it after a day, choose another place: wet roots rot.', 'Test the soil, and lime it if needed, 3 months before planting.', 'Plant the windbreak first.', 'Mark the rows with string so that both diagonals of a block are the same.', 'Dig the holes and keep the top soil apart. Put it back first, with compost.', $daily ? 'Lay the main pipe and drip lines, and run them for an hour to test.' : 'Make a basin around each tree to hold rain.', 'Plant on a cool, cloudy day. The graft stays a hand above the ground.', 'Give each tree 20 litres of water at once, then mulch, a hand away from the trunk.', 'Tie each to a stake and paint the trunk white against sunburn.'];
    }

    /** A close-up of the planting distance. */
    private function spacing(float $row, float $gap): void
    {
        $across = min(5, max(3, (int) floor(2.4 * $row / $gap)));
        $l = $gap * $across;
        $w = $row * 2;
        $d = new Drawing($l, $w, 'How far apart to plant', 860, 230);
        $d->rect(0, 0, $l, $w, '#efe3cb', Drawing::SOFT, 1);
        for ($i = 0; $i < 2; $i++) {
            for ($j = 0; $j < $across; $j++) {
                $d->dot($gap * ($j + 0.5), $row * ($i + 0.5), max(5, min(16, $d->px(min($row, $gap)) * 0.22)), Drawing::LEAF);
            }
        }
        $cm = fn (float $m) => $m < 1.5 ? round($m * 100).' cm' : self::m($m);
        $this->draw[] = ['title' => 'Spacing', 'svg' => $d->across($gap * 0.5, $gap * 1.5, 0, $cm($gap))->down(0, $row * 0.5, $row * 1.5, $cm($row))->svg()];
    }
}
