<?php

/*
| Zimbabwe's farming year, month by month. Dates suit most of the Highveld (natural
| regions II and III). Low, hot and dry areas start later and finish sooner.
| Each job: [who it is for, what to do, why or how]. "Who" is 'all', a group name from
| config/enterprises.php, or a comma list of enterprise keys.
*/
$cattle = 'beef,dairy';

return [
    1 => ['name' => 'Main rains', 'weather' => 'Warm and wet. A dry spell in mid-January is common.', 'jobs' => [
        ['maize,sorghum', 'Finish top-dressing and weed', 'Apply to moist soil, never just before a storm.'],
        ['maize', 'Scout for fall armyworm twice a week', 'Look for windowed leaves and fresh droppings in the whorl.'],
        ['tobacco', 'Reap, cure and control suckers', 'Reap ripe leaves only.'],
        ['tomatoes,potatoes', 'Spray to prevent blight', 'Protect before rain. Change the chemical group each time.'],
        [$cattle, 'Dip every 5, 4 and 4 days', 'Ticks peak in the rains and carry January disease.'],
        ['Poultry', 'Keep litter dry', 'Wet litter brings coccidiosis and ammonia.'],
        ['sugar_beans', 'Plant the late summer crop', 'It should ripen after the heavy rain has passed.']]],
    2 => ['name' => 'Late rains', 'weather' => 'Warm and wet, starting to ease.', 'jobs' => [
        [$cattle, 'Cut and dry hay while the grass is green', 'Hay cut now has far more protein than hay cut in May.'],
        ['goats,sheep', 'Check eyelids for worm anaemia', 'Pale eyelids need treatment. Treat only the animals that need it.'],
        ['maize,soybeans', 'Watch for leaf diseases and plan harvest labour', 'Order bags and check your dryer or crib.'],
        ['apples', 'Pick early varieties and net against birds', 'Pick in the cool of the morning and handle fruit like eggs.'],
        ['Vegetables', 'Sow seedbeds for the winter market', 'Cabbage, onion and tomato seedlings for March and April.']]],
    3 => ['name' => 'End of the rains', 'weather' => 'Rain fades and nights cool.', 'jobs' => [
        ['onions', 'Transplant or sow onions', 'They form bulbs as days grow longer.'],
        ['wheat', 'Book seed, fertiliser, water and power for winter wheat', 'Late planting loses yield quickly.'],
        [$cattle, 'Make silage and store crop residues', 'Fill the feed store before the dry season starts.'],
        ['tobacco', 'Grade and book your sale', 'Selling floors usually open in March or April.'],
        ['apples', 'Pick the main crop and store it cool', 'Sort out bruised fruit first.'],
        ['all', 'Repair dams, tanks and pipes', 'Store what the last rains bring.']]],
    4 => ['name' => 'Harvest begins', 'weather' => 'Dry, cool evenings.', 'jobs' => [
        ['maize,soybeans,groundnuts,sorghum,cotton', 'Harvest and dry', 'Store grain at 12.5% moisture or below. Damp groundnuts and maize grow poison.'],
        ['wheat', 'Prepare land and test the irrigation', 'Plant from late April to the end of May.'],
        ['potatoes', 'Harvest summer potatoes', 'Let skins set for two weeks before lifting.'],
        [$cattle.',goats,sheep', 'Wean, weigh and decide what to sell', 'Sell what your winter feed cannot carry while animals are still fat.'],
        ['bees', 'Harvest the main honey crop', 'Leave the colony enough for winter.']]],
    5 => ['name' => 'Dry season starts', 'weather' => 'Cool and dry. First frost in low places.', 'jobs' => [
        ['wheat', 'Finish planting winter wheat', 'By the end of May.'],
        [$cattle, 'Start the protein lick and count your feed', 'Begin before cattle lose weight.'],
        ['all', 'Cut fireguards around fields, grazing and buildings', 'Do it before the end of July.'],
        ['Vegetables', 'Cover young plants against frost', 'Water in the early morning on frosty days.'],
        ['maize,sorghum', 'Treat and store grain against weevils and grain borer', 'Clean the store before new grain goes in.']]],
    6 => ['name' => 'Winter', 'weather' => 'Cold nights, frost, no rain.', 'jobs' => [
        ['Poultry', 'Hold brooder heat through the night', 'Cold chicks huddle, stop eating and die.'],
        ['apples', 'Prune while the trees sleep', 'Open the middle of the tree and disinfect tools between trees.'],
        ['citrus', 'Pick and sell', 'Leave fruit to colour fully.'],
        ['goats,sheep', 'Give warm, dry night pens', 'Most kids and lambs are lost to cold and wet.'],
        ['all', 'Take soil samples', 'Results come back in time to lime before the rains.']]],
    7 => ['name' => 'Deep winter', 'weather' => 'Cold and dry, with frost.', 'jobs' => [
        ['all', 'Spread lime where the soil test says so', 'Lime needs months to work.'],
        ['wheat', 'Irrigate and top-dress', 'Do not let it go short of water at flowering.'],
        [$cattle, 'Check body condition and pregnant cows', 'Feed thin, pregnant cows first.'],
        ['apples', 'Finish pruning and plan the rest-breaking spray', 'Warm winters leave buds asleep. Ask an agronomist for product and timing.'],
        ['tobacco', 'Sow seedbeds only on the legal dates', 'Check this season\'s dates with TIMB and your extension officer.']]],
    8 => ['name' => 'Windy and warming', 'weather' => 'Dry and windy. Veld fires are a danger.', 'jobs' => [
        ['potatoes', 'Plant the early irrigated crop once frost has passed', 'Use certified seed.'],
        ['tomatoes,butternut,peppers', 'Transplant for the early summer market', 'Frost-free places first.'],
        [$cattle, 'Feed through the hungry months', 'August to October is when most animals die of hunger.'],
        ['mango,avocado,macadamia', 'Protect flowers and irrigate', 'Avoid sprays that harm bees.'],
        ['maize,soybeans,cotton', 'Order seed and fertiliser early', 'Prices and queues grow in October.']]],
    9 => ['name' => 'Hot and dry', 'weather' => 'Hot days. Grass and water are at their lowest.', 'jobs' => [
        ['wheat', 'Harvest before the first storms', 'Rain on ripe wheat lowers its grade.'],
        ['tobacco', 'Plant irrigated tobacco on the legal date', 'Not before the first of September.'],
        ['Poultry', 'Prepare for heat', 'Open the sides, add drinkers and keep birds quiet at midday.'],
        ['all', 'Check how many days of water are left', 'Use the "Days of water left" calculator.'],
        ['apples', 'Watch bud break and protect against scab', 'Thin fruit from October.']]],
    10 => ['name' => 'Hottest month', 'weather' => 'Very hot. First thunderstorms, which are not yet reliable.', 'jobs' => [
        ['maize,soybeans,sorghum,groundnuts,cotton', 'Prepare land and check your planter', 'Do not plant on the first shower. Wait for soil wet to a hand\'s depth and rain in the forecast.'],
        ['maize', 'Plant irrigated maize', 'Early maize earns green-mealie prices.'],
        ['Poultry', 'Place Christmas broilers from early November', 'Count 6 weeks back from the week people buy.'],
        [$cattle, 'Vaccinate before the rains', 'Ask your vet about anthrax, blackleg, lumpy skin and botulism.'],
        ['fish', 'Stock ponds as water warms', 'Tilapia grow best in warm water.']]],
    11 => ['name' => 'Rains begin', 'weather' => 'Storms, hail risk and humid heat.', 'jobs' => [
        ['maize,soybeans,groundnuts,cotton,sorghum,tobacco', 'Plant with the first good rains', 'Each week of delay costs yield. Split plantings to spread the risk.'],
        [$cattle, 'Start dipping every 5, 4 and 4 days', 'Protect new calves too.'],
        [$cattle.',goats,sheep', 'Move slowly from dry to green grass', 'Sudden lush grass causes bloat and scours. Dose for worms if tests call for it.'],
        ['pigs', 'Check fences and visitors', 'African swine fever spreads faster in the rains.'],
        ['bees', 'Inspect hives as flowers open', 'Add space for new honey.']]],
    12 => ['name' => 'Rains set in', 'weather' => 'Warm and wet. Rivers and disease pressure rise.', 'jobs' => [
        ['maize,sorghum', 'Finish planting, then weed in the first three weeks', 'After about 20 December use short-season varieties.'],
        ['maize', 'Top-dress at knee height and scout for armyworm', 'Split the nitrogen on sandy soil.'],
        ['Poultry', 'Sell Christmas birds and rest the house', 'Prices usually fall in January, so place fewer chicks.'],
        ['tomatoes,potatoes', 'Protect against blight', 'Rain and warm nights spread it in days.'],
        [$cattle, 'Start the mating season', 'Calves then arrive just before the next rains. Test the bull first.']]],
];
