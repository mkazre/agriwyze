<?php

/*
| The enterprise catalogue. Adding an entry here creates a complete workspace:
| start form, task calendar, daily record fields, KPIs and the AI Doctor's context.
|
| engine : which KPI engine CycleMetrics uses
| days   : usual length in days (null = continuous)
| fields : daily record fields shown for this enterprise
| tasks  : [day offset, title, instructions]
|
| Task calendars are starting points. Vaccines, medicines and chemicals always
| follow the local vet, hatchery, agronomist and product label.
*/

$vax = 'Follow the vaccination plan from your vet or hatchery. Record product, batch number and withdrawal days.';
$poultryStart = [
    [-3, 'Clean, disinfect and rest the house', 'Remove old litter, wash, disinfect, close gaps and lay dry litter.'],
    [-1, 'Pre-heat the brooder', 'Litter should be warm before chicks arrive. Test drinkers, feeders and the backup heat source.'],
    [0, 'Receive chicks', 'Count, weigh a sample, check navels and legs. Water first, then feed. Watch how they spread out under the heat.'],
    [1, 'Crop-fill check', 'Feel 30 crops: nearly all should be soft and full. If not, fix heat, water and feed access today.'],
    [7, 'Week 1 weigh-in and vaccination check', $vax],
    [14, 'Week 2 weigh-in and vaccination check', $vax],
];
$crop = fn (int $days, array $extra = []) => [
    [-21, 'Soil sample and test', 'Take 15 to 20 cores in a zig-zag. Lime and fertiliser rates should come from the result.'],
    [-7, 'Prepare land and check irrigation', 'Finish beds or ridges and test water delivery across the whole block.'],
    [0, 'Plant', 'Record variety, seed lot, spacing and basal fertiliser.'],
    [10, 'Emergence or take count', 'Count three 10 m row sections. Gap-fill while plants can still catch up.'],
    [14, 'First pest and disease scout', 'Check 10 plants at 5 points, including leaf undersides. Scan anything odd with the Doctor.'],
    [21, 'First weeding', 'Weeds in the first weeks cost the most yield.'],
    [28, 'Top-dressing check', 'Apply to moist soil at the rate from your soil test.'],
    ...$extra,
    [max(30, $days - 14), 'Pre-harvest check', 'Confirm buyer, crates, transport and that every spray is past its pre-harvest interval.'],
    [$days, 'Start harvest', 'Harvest in the cool of the day. Grade, weigh and record losses with a reason.'],
];
$fruit = [
    [0, 'Map trees and record rootstock', 'Record variety, rootstock, spacing and planting year for each block.'],
    [14, 'Orchard floor and irrigation check', 'Check every emitter. Mulch, keeping it clear of the trunk.'],
    [30, 'Monthly pest and disease scout', 'Walk 10 trees per block. Check traps, new growth and fruit.'],
    [60, 'Leaf sample', 'Send leaves of the right age to a laboratory to guide feeding.'],
    [90, 'Prune and train', 'Disinfect tools between trees. Remove dead and diseased wood.'],
    [120, 'Fruit thinning and support', 'Protect branches and fruit size.'],
    [180, 'Yield estimate', 'Count fruit on 5 percent of trees. Book buyers and labour early.'],
];
$herd = [
    [0, 'Identify and weigh every animal', 'Tag, record brand mark, body condition and weight.'],
    [7, 'Parasite check', 'Check gums and eyelids, dung and coat. Treat on evidence to slow resistance.'],
    [30, 'Monthly weigh and body condition score', 'Act on animals losing condition.'],
    [60, 'Hoof, teeth and udder check', 'Mark poor performers for culling.'],
    [90, 'Herd health visit', $vax],
    [120, 'Breeding review', 'Pregnancy-check exposed females and review open days.'],
];
$c = fn ($name, $icon, $group, $unit, $days, $perHa, $row, $plant, $sales = '4000', $extra = []) => [
    'name' => $name, 'icon' => $icon, 'group' => $group, 'engine' => 'crop', 'unit' => $unit, 'days' => $days, 'sales' => $sales,
    'target_yield_ha' => $perHa, 'row_cm' => $row, 'plant_cm' => $plant, 'fields' => ['rain_mm', 'water_l', 'temp_min', 'temp_max'],
    'tasks' => $group === 'Fruits' ? $fruit : $crop($days, $extra), 'doctor' => 'plant',
];
$a = fn ($name, $icon, $group, $engine, $unit, $days, $fields, $tasks, $sales = '4010', $more = []) => [
    'name' => $name, 'icon' => $icon, 'group' => $group, 'engine' => $engine, 'unit' => $unit, 'days' => $days, 'fields' => $fields,
    'tasks' => $tasks, 'sales' => $sales, 'doctor' => 'animal',
] + $more;
$birdFields = ['deaths', 'culls', 'feed_kg', 'water_l', 'avg_weight_kg', 'temp_min', 'temp_max'];
$herdFields = ['deaths', 'culls', 'feed_kg', 'water_l', 'avg_weight_kg'];

return ['types' => [
    // Poultry
    'broilers' => $a('Broilers', 'hen', 'Poultry', 'broiler', 'birds', 42, $birdFields, [...$poultryStart,
        [21, 'Week 3 weigh-in and feed change', 'Move to grower feed as the feed supplier advises. Open space and ventilation.'],
        [28, 'Confirm buyers', 'Lock in buyers before finishing. Run "Sell now or wait" from today.'],
        [35, 'Pre-sale weigh and withdrawal check', 'Weigh 50 birds. No bird leaves inside a medicine withdrawal period.'],
        [42, 'Clear the house', 'Sell, close the batch and compare it with your last one.'],
    ], more: ['target_weight' => 2.2, 'target_fcr' => 1.7, 'target_mortality' => 5]),
    'layers' => $a('Layers', 'egg', 'Poultry', 'layer', 'birds', 560, [...$birdFields, 'eggs', 'eggs_broken'], [...$poultryStart,
        [112, 'Light and nest preparation', 'Prepare nests and increase light gradually, as the breed guide advises.'],
        [126, 'Change to layer feed', 'Move across over a week near first egg.'],
        [180, 'Peak lay review', 'Compare hen-day percentage with the breed standard.'],
        [420, 'Replacement decision', 'Compare the margin of keeping this flock with a new one.'],
    ], '4030', ['target_mortality' => 8]),
    'roadrunners' => $a('Free-range chickens', 'hen', 'Poultry', 'broiler', 'birds', 140, [...$birdFields, 'eggs'], [...$poultryStart,
        [42, 'Move to range', 'Rotate the range, provide shade and a predator-proof night house.'],
        [90, 'Parasite check', 'Look for worms, mites and fleas.'],
    ], more: ['target_weight' => 2.0, 'target_fcr' => 3.5, 'target_mortality' => 10]),
    'turkeys' => $a('Turkeys', 'hen', 'Poultry', 'broiler', 'birds', 140, $birdFields, $poultryStart, more: ['target_weight' => 9, 'target_fcr' => 2.6, 'target_mortality' => 8]),

    // Livestock
    'dairy' => $a('Dairy cattle', 'cow', 'Livestock', 'dairy', 'cows', null, [...$herdFields, 'milk_l'], [...$herd,
        [1, 'Start daily mastitis check', 'Strip each quarter before milking. Keep milk from treated cows out of the tank.'],
        [14, 'Milk quality test', 'Test fat, solids and cell count. Clean milking equipment to standard.'],
    ], '4020'),
    'beef' => $a('Beef cattle', 'cow', 'Livestock', 'herd', 'head', null, $herdFields, $herd),
    'goats' => $a('Goats', 'goat', 'Livestock', 'herd', 'head', null, [...$herdFields, 'milk_l'], $herd),
    'sheep' => $a('Sheep', 'sheep', 'Livestock', 'herd', 'head', null, $herdFields, $herd),
    'pigs' => $a('Pigs', 'pig', 'Livestock', 'herd', 'pigs', 170, $herdFields, [
        [0, 'Quarantine and weigh', 'Keep new pigs apart. Never feed swill containing meat.'],
        [7, 'Biosecurity check', 'Fence, footbath, visitor log. African swine fever has no cure.'],
        [28, 'Weigh and sort', 'Group by size to reduce fighting and uneven growth.'],
        [90, 'Change to finisher ration', 'Use the ration optimiser to price the change.'],
        [150, 'Pre-sale weigh and withdrawal check', 'Check back fat and withdrawal periods.'],
    ]),
    'rabbits' => $a('Rabbits', 'rabbit', 'Livestock', 'herd', 'rabbits', 84, $herdFields, [
        [0, 'Prepare hutches', 'Dry, shaded and draught-free. Provide a nest box before kindling.'],
        [35, 'Wean and sex kits', 'Weigh litters and move weaners to clean hutches.'],
        [84, 'Market weigh', 'Record weight and feed used.'],
    ]),
    'fish' => $a('Fish (tilapia)', 'fish', 'Aquaculture and bees', 'fish', 'fish', 180, ['deaths', 'feed_kg', 'avg_weight_kg', 'temp_min', 'temp_max'], [
        [-7, 'Prepare the pond', 'Lime if a water test calls for it, fill through a screen and check pH.'],
        [0, 'Stock fingerlings', 'Float the bags to equalise temperature before release.'],
        [1, 'Start dawn oxygen check', 'Fish gasping at the surface at dawn means low oxygen. Stop feeding and aerate.'],
        [30, 'Sample weigh', 'Net 30 fish and adjust the ration to body weight.'],
        [180, 'Harvest', 'Stop feeding the day before. Have ice ready.'],
    ], more: ['target_weight' => 0.4, 'target_fcr' => 1.6, 'target_mortality' => 15]),
    'bees' => $a('Beekeeping', 'hive', 'Aquaculture and bees', 'bees', 'hives', null, ['deaths'], [
        [0, 'Site hives', 'Near water and forage, away from people and sprayed fields.'],
        [14, 'Hive inspection', 'Check queen, brood pattern, stores and pests.'],
        [90, 'Honey check', 'Harvest only capped combs and leave stores for the colony.'],
    ]),

    // Field crops (kg/ha targets are planning defaults; replace them with your own history)
    'maize' => $c('Maize', 'maize', 'Field crops', 'ha', 130, 5000, 75, 30, extra: [[18, 'Fall armyworm scout', 'Check the whorl of 100 plants. Treat on threshold and rotate chemical groups.']]),
    'soybeans' => $c('Soya beans', 'pea', 'Field crops', 'ha', 120, 2500, 45, 5),
    'wheat' => $c('Winter wheat', 'wheat', 'Field crops', 'ha', 125, 5500, 20, 3),
    'groundnuts' => $c('Groundnuts', 'nut', 'Field crops', 'ha', 130, 2000, 45, 10, extra: [[100, 'Maturity scrape test', 'Lift plants and check inner pod colour. Dry fast to prevent aflatoxin.']]),
    'sugar_beans' => $c('Sugar beans', 'pea', 'Field crops', 'ha', 90, 1800, 45, 10),
    'sorghum' => $c('Sorghum and millet', 'wheat', 'Field crops', 'ha', 115, 2000, 75, 15),
    'tobacco' => $c('Tobacco', 'leaf', 'Field crops', 'ha', 120, 2200, 120, 56, extra: [[65, 'Top and control suckers', 'Top at the right stage and control suckers.'], [75, 'Curing plan', 'Check barns, fuel stock and curing schedule.']]),
    'cotton' => $c('Cotton', 'cotton', 'Field crops', 'ha', 160, 1500, 100, 30),

    // Vegetables
    'tomatoes' => $c('Tomatoes', 'tomato', 'Vegetables', 'ha', 85, 50000, 120, 40, extra: [[25, 'Stake and train', 'Tie loosely and remove lower leaves.'], [30, 'Blight and leafminer check', 'Scout twice a week in wet or cool weather.']]),
    'onions' => $c('Onions', 'onion', 'Vegetables', 'ha', 140, 35000, 20, 8, extra: [[110, 'Stop irrigation for curing', 'Stop when tops begin to fall.']]),
    'cabbage' => $c('Cabbage', 'cabbage', 'Vegetables', 'ha', 85, 45000, 60, 45),
    'leafy_greens' => $c('Leafy greens (covo, rape)', 'leaf', 'Vegetables', 'ha', 45, 25000, 45, 30),
    'potatoes' => $c('Potatoes', 'potato', 'Vegetables', 'ha', 110, 25000, 90, 30, extra: [[30, 'Ridge up', 'Cover tubers to prevent greening and tuber moth.']]),
    'peppers' => $c('Peppers', 'pepper', 'Vegetables', 'ha', 80, 25000, 75, 40),
    'butternut' => $c('Butternut', 'pumpkin', 'Vegetables', 'ha', 95, 18000, 150, 40, extra: [[40, 'Pollination check', 'Look for bee activity in the morning. Never spray open flowers.']]),
    'peas' => $c('Peas and fine beans', 'pea', 'Vegetables', 'ha', 60, 7000, 60, 7),

    // Fruits
    'apples' => $c('Apples', 'apple', 'Fruits', 'ha', null, 20000, 400, 200),
    'avocado' => $c('Avocado', 'avocado', 'Fruits', 'ha', null, 12000, 700, 500),
    'citrus' => $c('Citrus', 'citrus', 'Fruits', 'ha', null, 30000, 600, 400),
    'mango' => $c('Mango', 'mango', 'Fruits', 'ha', null, 12000, 800, 500),
    'banana' => $c('Bananas', 'banana', 'Fruits', 'ha', null, 30000, 300, 200),
    'blueberry' => $c('Blueberries', 'berry', 'Fruits', 'ha', null, 10000, 300, 80),
    'macadamia' => $c('Macadamia', 'nut', 'Fruits', 'ha', null, 3000, 800, 400),
    'strawberry' => $c('Strawberries', 'strawberry', 'Fruits', 'ha', null, 25000, 40, 30),
]];
