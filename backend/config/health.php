<?php

/*
| The treatment programme of every enterprise: what a good farmer does, and when.
| App\Services\Programme turns it into dated tasks. The farmer can change any line.
|
| [key, title, medicine keys, when, mode, why, more]
| when : day   = days of age (birds, pigs, crops) or days after starting (herds)
|        every = repeat after this many days, or a rhythm such as '5,4,4'
|        until = last day it may be done
|        month = only in these months; without "every", once a year on the 1st
| mode : do    = part of the routine
|        check = look first, and treat only if you find it
|        vet   = arrange it with a vet
| more : off   = listed but switched off until the farmer needs it, with the reason
|        how   = what to do when there is no medicine, or before it
*/

$check = fn (string $key, string $title, array $use, array $when, string $why, string $how) => [$key, $title, $use, $when, 'check', $why, ['how' => $how]];

$cocci = fn (int $from, int $to) => $check('cocci', 'Look for coccidiosis', ['amprolium'], ['day' => $from, 'every' => 7, 'until' => $to], 'It kills young birds in days, and is cheap to stop on the first day.', 'Walk through the house. Look for blood or brown foam in the droppings, and birds that huddle with ruffled feathers.');
$mites = fn (int $from) => $check('mites', 'Look for mites and lice', ['poultry-dust'], ['day' => $from, 'every' => 30], 'Mites drink blood at night. Hens lay less and turn pale.', 'Go in after dark with a torch. Look under the wings, round the vent, and in the cracks of nests and perches.');
$worms = fn (int $from) => $check('worms', 'Check for worms and treat if needed', ['fenbendazole'], ['day' => $from, 'every' => 90], 'Worms eat the feed you pay for.', 'Look for thin birds, pale combs and worms in fresh droppings. If you keep birds on the ground, treat every 3 months.');

$cattle = [
    ['dip-wet', 'Dip or spray against ticks (5-4-4)', ['amitraz'], ['day' => 0, 'every' => '5,4,4', 'month' => [11, 12, 1, 2, 3]], 'do', 'Ticks carry January disease, redwater and heartwater. In the rains they need 4 to 5 days to pass it on, so this rhythm stops them.', []],
    ['dip-dry', 'Dip or spray against ticks', ['amitraz'], ['day' => 0, 'every' => 14, 'month' => [4, 5, 6, 7, 8, 9, 10]], 'do', 'There are fewer ticks in the dry months, so every second week is enough. Go back to 5-4-4 if you see many.', []],
    ['lumpy', 'Vaccinate against lumpy skin disease', ['lumpy-skin'], ['month' => [8]], 'do', 'Insects bring it with the rains. The vaccine needs time to work first.', []],
    ['anthrax', 'Vaccinate against anthrax', ['anthrax'], ['month' => [9]], 'do', 'Anthrax kills without warning, and people can die from the meat.', []],
    ['blackleg', 'Vaccinate against blackleg and botulism', ['blackleg'], ['month' => [10]], 'do', 'Blackleg kills the best young cattle. Botulism comes from chewing old bones in the dry season.', []],
    $check('january', 'Look for January disease', ['buparvaquone'], ['day' => 0, 'every' => 7, 'month' => [12, 1, 2, 3, 4]], 'It kills more cattle in Zimbabwe than anything else, and the medicine works only in the first days.', 'Feel for swollen glands below the ear and in front of the shoulder. Look for cloudy eyes, hard breathing, and animals that stand apart. Fever above 39.5 °C needs a vet today.'),
    ['brucella', 'Vaccinate heifers against brucellosis', ['brucella'], ['month' => [6]], 'vet', 'It causes abortion, and people catch it from raw milk. Your vet may also test the herd.', []],
];
$wormsHerd = fn (string $med, array $months, string $eyes) => $check('worms', 'Check for worms and treat those that need it', [$med, 'levamisole'], ['month' => $months, 'day' => 0, 'every' => 21], 'Treating only the ones that need it keeps the medicine working for years.', $eyes);
$small = [
    ['clostridial', 'Vaccinate against pulpy kidney and tetanus', ['pulpy-kidney'], ['month' => [8]], 'do', 'It takes the fattest young animals overnight when the grass turns green.', []],
    $check('worms', 'Check eyelids for worms', ['albendazole', 'levamisole'], ['day' => 0, 'every' => 21, 'month' => [11, 12, 1, 2, 3, 4]], 'The wireworm drinks blood and is the biggest killer of small stock in the rains.', 'Pull down the lower eyelid of each animal. Red or pink is good. Pale pink or white: treat that animal today. Also treat any with a swollen jaw or diarrhoea.'),
    $check('worms-dry', 'Check eyelids for worms', ['albendazole', 'levamisole'], ['day' => 0, 'every' => 60, 'month' => [5, 6, 7, 8, 9, 10]], 'Worms are fewer in the dry months, but weak animals still need help.', 'Pull down the lower eyelid of each animal. Pale pink or white: treat that animal today.'),
    ['dip', 'Dip or spray against ticks and mange', ['amitraz'], ['day' => 0, 'every' => 14, 'month' => [11, 12, 1, 2, 3, 4]], 'do', 'Ticks carry heartwater, which kills within days.', []],
    $check('feet', 'Check and trim hooves', ['wound'], ['day' => 14, 'every' => 60], 'A lame animal does not graze, and loses weight first.', 'Lift each foot. Trim the overgrown edge level with the sole and clean between the toes. Smell for rot.'),
];

$scout = fn (array $use, string $look, int $from = 14, int $every = 7) => $check('scout', 'Walk the field and look for pests', $use, ['day' => $from, 'every' => $every], 'Pests found early cost one spray. Found late, they cost the crop.', 'Stop at 5 places and look at 10 plants at each, also under the leaves. '.$look.' Not sure what it is? Take a photo with the Doctor.');
$orchard = fn (array $use, string $look, array $months, int $every = 14) => $check('scout', 'Walk the orchard and look for pests', $use, ['day' => 0, 'every' => $every, 'month' => $months], 'Pests found early cost one spray. Found late, they cost the harvest.', 'Look at 10 trees in each block: new leaves, stems and fruit. '.$look.' Not sure what it is? Take a photo with the Doctor.');
$plant = ['basal', 'Put down planting fertiliser', ['basal'], ['day' => 0], 'do', 'Young roots need food close by in the first weeks.', []];
$lime = ['lime', 'Spread lime if the soil is acid', ['lime'], ['day' => -28], 'check', 'In acid soil the plant cannot use the fertiliser you pay for.', ['how' => 'Look at your soil test. Lime only if the pH is below 5.5.']];
$feed = fn (int $day, string $n = '', string $why = 'Leaves turn pale and growth stops when nitrogen runs out.') => ['feed'.$n, 'Top-dress with nitrogen', ['nitrogen'], ['day' => $day], 'do', $why, []];

return [
    // ---- Poultry ------------------------------------------------------------------
    'broilers' => [
        ['vitamins', 'Vitamins for new chicks', ['vitamins'], ['day' => 1], 'do', 'Travel dries chicks out. Three days of vitamins gives them a strong start.', []],
        ['nd-ib', 'Vaccinate: Newcastle and bronchitis', ['nd-ib'], ['day' => 7], 'do', 'Newcastle can kill every bird in the house. There is no cure.', []],
        ['gumboro', 'Vaccinate: Gumboro, first dose', ['gumboro'], ['day' => 14], 'do', 'Gumboro destroys the bird\'s defence, so every other disease gets in.', []],
        ['lasota', 'Vaccinate: Newcastle, second dose', ['lasota'], ['day' => 18], 'do', 'The first dose fades just as birds become heavy.', []],
        ['gumboro-2', 'Vaccinate: Gumboro, second dose', ['gumboro'], ['day' => 23], 'do', 'Some chicks still had protection from their mother at the first dose, and it did not take.', []],
        $cocci(16, 35),
    ],
    'layers' => [
        ['vitamins', 'Vitamins for new chicks', ['vitamins'], ['day' => 1], 'do', 'Travel dries chicks out. Three days of vitamins gives them a strong start.', []],
        ['nd-ib', 'Vaccinate: Newcastle and bronchitis', ['nd-ib'], ['day' => 7], 'do', 'Newcastle can kill every bird in the house. There is no cure.', []],
        ['gumboro', 'Vaccinate: Gumboro, first dose', ['gumboro'], ['day' => 16], 'do', 'Gumboro destroys the bird\'s defence, so every other disease gets in.', []],
        ['gumboro-2', 'Vaccinate: Gumboro, second dose', ['gumboro'], ['day' => 23], 'do', 'Some chicks still had protection from their mother at the first dose, and it did not take.', []],
        ['lasota', 'Vaccinate: Newcastle, second dose', ['lasota'], ['day' => 30], 'do', 'Protection from the first dose is fading.', []],
        $cocci(18, 84),
        ['pox', 'Vaccinate: fowl pox', ['fowl-pox'], ['day' => 56], 'do', 'Pox closes eyes and stops laying for weeks. One dose lasts for life.', []],
        ['coryza', 'Vaccinate: coryza, first dose', ['coryza'], ['day' => 63], 'do', 'A swollen face and foul smell in lay can cost a third of your eggs.', []],
        ['lasota-2', 'Vaccinate: Newcastle, third dose', ['lasota'], ['day' => 77], 'do', 'Keeps birds safe until the long-lasting vaccine at 16 weeks.', []],
        ['coryza-2', 'Vaccinate: coryza, second dose', ['coryza'], ['day' => 98], 'do', 'The first dose alone does not last through lay.', []],
        ['worms-pre', 'Deworm before they start to lay', ['fenbendazole'], ['day' => 105], 'do', 'Clean birds come into lay on time.', []],
        ['killed', 'Vaccinate: Newcastle, bronchitis and egg drop', ['layer-killed'], ['day' => 112], 'do', 'This one protects through the whole laying year.', []],
        ['lasota-lay', 'Vaccinate: Newcastle in lay', ['lasota'], ['day' => 180, 'every' => 60], 'do', 'Keeps protection high. Do it in the cool of the morning, so laying does not drop.', []],
        $worms(200), $mites(90),
    ],
    'roadrunners' => [
        ['nd', 'Vaccinate: Newcastle eye drop', ['nd-village'], ['day' => 7], 'do', 'Newcastle can kill every chicken in the village in a week. There is no cure.', []],
        ['gumboro', 'Vaccinate: Gumboro', ['gumboro'], ['day' => 14], 'do', 'Gumboro destroys the bird\'s defence, so every other disease gets in.', []],
        ['nd-again', 'Vaccinate: Newcastle eye drop, every 3 months', ['nd-village'], ['day' => 30, 'every' => 90], 'do', 'Each dose lasts about 3 months. New birds need it too.', []],
        ['pox', 'Vaccinate: fowl pox', ['fowl-pox'], ['day' => 49], 'do', 'Mosquitoes carry it in the rains. One dose lasts for life.', []],
        $cocci(18, 70), $worms(60), $mites(45),
    ],
    'turkeys' => [
        ['vitamins', 'Vitamins for new poults', ['vitamins'], ['day' => 1], 'do', 'Poults are slow to find feed and water. This helps them through.', []],
        ['nd-ib', 'Vaccinate: Newcastle, first dose', ['lasota'], ['day' => 7], 'do', 'Newcastle can kill every bird. There is no cure.', []],
        ['lasota', 'Vaccinate: Newcastle, second dose', ['lasota'], ['day' => 24], 'do', 'Protection from the first dose is fading.', []],
        ['pox', 'Vaccinate: pox', ['fowl-pox'], ['day' => 49], 'do', 'Pox scabs on the face stop turkeys eating.', []],
        ['lasota-again', 'Vaccinate: Newcastle, every 3 months', ['lasota'], ['day' => 70, 'every' => 90], 'do', 'Turkeys live longer than broilers, so they need it again.', []],
        $cocci(18, 70), $worms(56), $mites(60),
        $check('blackhead', 'Look for blackhead', [], ['day' => 28, 'every' => 14], 'Chickens carry it without being ill, and it kills turkeys.', 'Look for yellow, watery droppings and drooping birds. Keep turkeys off ground that chickens used. If you see it, scan with the Doctor and call a vet today.'),
    ],

    // ---- Livestock ------------------------------------------------------------------
    'beef' => [...$cattle, $wormsHerd('albendazole', [12, 2, 5], 'Look for thin animals, a rough coat, pale eyelids, a swollen jaw or diarrhoea. Always treat calves after weaning.')],
    'dairy' => [...$cattle, $wormsHerd('fenbendazole', [12, 2, 5], 'Look for thin animals, a rough coat, pale eyelids, a swollen jaw or diarrhoea. Always treat calves after weaning.'),
        $check('mastitis', 'Test every quarter for mastitis', ['mastitis'], ['day' => 0, 'every' => 7], 'One bad quarter can cut a cow\'s milk by a fifth, and spoil the whole tank.', 'Strip the first milk onto a dark cup and look for clots. Feel for heat or hardness. Use a paddle test if you have one.'),
        ['dry-off', 'Dry off cows that calve in 60 days', ['dry-cow'], ['day' => 14, 'every' => 30], 'vet', 'Two months of rest gives more milk next time, and heals the udder.', []],
    ],
    'goats' => [...$small],
    'sheep' => [...$small],
    'pigs' => [
        ['mange', 'Treat for mange and roundworm', ['ivermectin'], ['day' => 7], 'do', 'Itching pigs grow slowly. Treat new pigs before they join the others.', []],
        ['worms', 'Deworm growing pigs', ['fenbendazole'], ['day' => 60], 'do', 'Worms scar the liver and slow growth by weeks.', []],
        $check('health', 'Look for sick pigs', ['tylosin', 'oxytet'], ['day' => 3, 'every' => 7], 'African swine fever has no cure. Seeing it on the first day can save your neighbours, and tylosin or oxytetracycline can save pigs with other illness.', 'Look for pigs that do not come to feed, red or blue skin, cough, or bloody dung. If several are ill or die, move nothing and call the state vet at once.'),
        ['iron', 'Iron for piglets at 3 days', ['iron'], ['day' => 3, 'every' => 30], 'do', 'Sow milk has almost no iron.', ['off' => 'Switch this on if your sows are having piglets.']],
        ['sows', 'Vaccinate breeding pigs', ['erysipelas'], ['month' => [3, 9]], 'vet', 'It prevents small and dead litters.', ['off' => 'Switch this on if you keep sows or boars.']],
    ],
    'rabbits' => [
        $check('ears', 'Look inside the ears for mange', ['ivermectin'], ['day' => 7, 'every' => 14], 'Ear mange is painful, spreads through the whole house, and is easy to see early.', 'Look for brown crust inside the ear, and scratching. Your vet gives the injection.'),
        $check('bellies', 'Look for diarrhoea and bloat', [], ['day' => 3, 'every' => 7], 'It kills young rabbits within a day.', 'Look for dirty tails and hard, round bellies. Give hay and clean water only, take away greens, and clean the cage. If more than one is ill, scan with the Doctor.'),
        ['clean', 'Disinfect the empty hutches', ['disinfect'], ['day' => 84, 'every' => 84], 'do', 'Germs from one litter wait for the next.', []],
    ],

    // ---- Fish and bees ------------------------------------------------------------------
    'fish' => [
        ['lime', 'Lime the pond floor if it is acid', ['pond-lime'], ['day' => -14], 'check', 'Fish grow slowly in acid water, and it never turns green.', ['how' => 'Test the water or soil with a pH strip. Lime only if it is below 6.5.']],
        $check('green', 'Check the green colour of the water', ['manure'], ['day' => 7, 'every' => 7, 'until' => 150], 'Green water is free feed. Too green, and fish run out of air at night.', 'Put your arm in up to the elbow. If you can still see your hand, add manure. If the hand is gone at 20 cm, add none and let in fresh water.'),
        $check('skin', 'Look for spots and sores', ['salt-bath'], ['day' => 14, 'every' => 14], 'Skin disease spreads fast in a full pond.', 'Net 10 fish. Look for white spots, cotton-like growth, red sores or torn fins.'),
    ],
    'bees' => [
        $check('mites', 'Count varroa mites', [], ['day' => 14, 'every' => 60], 'Mites weaken a hive slowly, then it is empty.', 'Put half a cup of bees (not the queen) in a jar with a mesh lid and 2 spoons of icing sugar. Roll it, wait 2 minutes, shake the sugar out and count. More than 9 mites is too many: remove drone brood and ask for help with a ticket. Do not use chemicals while honey is on the hive.'),
        $check('beetle', 'Look for hive beetle and wax moth', [], ['day' => 14, 'every' => 30], 'They ruin honey and combs in weak hives.', 'Open the hive in the cool of the day. Look for small black beetles running from light, and webs in the comb. Join weak hives and take out empty combs.'),
    ],

    // ---- Field crops ------------------------------------------------------------------
    'maize' => [$lime, $plant, $feed(21, '', 'Maize decides the size of the cob in these weeks.'), $feed(42, '-2', 'The second half feeds the grain.'),
        $check('armyworm', 'Look for fall armyworm', ['chlorantraniliprole', 'emamectin', 'bt'], ['day' => 12, 'every' => 5, 'until' => 70], 'It eats the growing point from inside, where spray cannot reach later.', 'Look into the funnel of 20 plants at 5 places. Treat if 20 of 100 young plants have fresh holes or wet droppings, or 40 of 100 when they are knee high.'),
        $check('leaves', 'Look for leaf disease and stem borer', ['tebuconazole', 'stem-borer'], ['day' => 35, 'every' => 14, 'until' => 90], 'Grey leaf spot takes the leaves that fill the grain.', 'Look at the leaves around the cob. Treat if spots reach the leaf below the cob before the silk dries.')],
    'soybeans' => [$lime, ['inoculant', 'Treat the seed with inoculant', ['inoculant'], ['day' => 0], 'do', 'The bacteria make nitrogen from the air, worth several bags of fertiliser for each hectare.', []], $plant,
        ['rust', 'Protect against rust at flowering', ['tebuconazole'], ['day' => 50], 'do', 'Soya rust can take half the crop in three weeks.', []], ['rust-2', 'Protect against rust again', ['tebuconazole'], ['day' => 71], 'do', 'One spray lasts about 3 weeks.', []],
        $scout(['chlorantraniliprole', 'acetamiprid'], 'Shake plants over a cloth: treat at more than 5 caterpillars or stink bugs in 1 metre of row.')],
    'wheat' => [$lime, $plant, $feed(21), $feed(42, '-2'), ['rust', 'Protect against rust', ['tebuconazole'], ['day' => 60], 'do', 'Rust moves on the wind and can empty the ears.', []], $scout(['aphid-wheat', 'tebuconazole'], 'Look for aphids on the stems and coloured dust on the leaves.')],
    'groundnuts' => [$lime, $plant, ['gypsum', 'Spread gypsum when pegs go down', ['gypsum'], ['day' => 45], 'do', 'Without calcium the pods stay empty.', []], ['leaf', 'Protect against leaf spot', ['mancozeb'], ['day' => 35, 'every' => 14], 'do', 'Leaf spot drops the leaves before the pods are full.', []], $scout(['acetamiprid', 'difenoconazole'], 'Look for aphids on the tips and brown spots with a yellow ring.')],
    'sugar_beans' => [$lime, $plant, $feed(21), ['leaf', 'Protect against rust and leaf spot', ['mancozeb'], ['day' => 28, 'every' => 14], 'do', 'Beans grow for a short time, so a sick leaf is never replaced.', []], $scout(['chlorantraniliprole', 'acetamiprid', 'copper'], 'Look for holes in pods, aphids, and wet brown spots.')],
    'sorghum' => [$lime, $plant, $feed(35), $check('aphids', 'Look for aphids, borers and armyworm', ['acetamiprid', 'chlorantraniliprole', 'stem-borer'], ['day' => 14, 'every' => 7], 'Aphids suck the plant dry in days when it is hot.', 'Look under the lower leaves for sticky, grey aphids, and into the funnel for caterpillars. When the heads fill, keep birds away.')],
    'tobacco' => [$lime, $plant, $feed(21), ['mould', 'Protect against blue mould and leaf spot', ['mancozeb'], ['day' => 14, 'every' => 10, 'until' => 60], 'do', 'Marked leaf sells in the lowest grades.', []], ['suckers', 'Control suckers after topping', ['suckers'], ['day' => 65], 'do', 'Suckers take the weight that belongs in the leaves.', []], $scout(['acetamiprid', 'bt', 'metalaxyl'], 'Look for aphids, budworm and wet spots.')],
    'cotton' => [$lime, $plant, $feed(56), $check('boll', 'Count bollworm eggs and caterpillars', ['chlorantraniliprole', 'emamectin', 'acetamiprid'], ['day' => 28, 'every' => 7, 'until' => 130], 'One bollworm eats several bolls.', 'Look at 24 plants. Treat if you find 12 or more eggs, or 6 or more small caterpillars. Look under leaves for aphids and red mites as well.')],

    // ---- Vegetables ------------------------------------------------------------------
    'tomatoes' => [$lime, $plant, ['blight', 'Protect against blight', ['mancozeb'], ['day' => 14, 'every' => 10], 'do', 'Blight kills a field in a week of wet weather, and nothing brings it back. In rain, spray every 7 days.', []], $feed(35, '', 'The first fruits are as big as a marble now, and take all the food.'), $feed(49, '-2'), $feed(63, '-3'),
        $scout(['chlorantraniliprole', 'metalaxyl', 'difenoconazole', 'abamectin', 'acetamiprid', 'emamectin'], 'Look for tunnels in leaves (Tuta), holes in fruit, fine webs, whitefly, and wet dark spots.', 10, 4)],
    'onions' => [$lime, $plant, $feed(24), $feed(45, '-2'), ['mildew', 'Protect against downy mildew and purple blotch', ['mancozeb'], ['day' => 28, 'every' => 14], 'do', 'Sick leaves make small bulbs that rot in store.', []], $scout(['acetamiprid', 'metalaxyl', 'difenoconazole'], 'Open the leaves near the neck: treat at more than 10 thrips on a plant. Look for silver streaks and purple spots.')],
    'cabbage' => [$lime, $plant, $feed(21), $feed(42, '-2'), $scout(['bt', 'chlorantraniliprole', 'soap', 'copper'], 'Look for small green caterpillars that drop on a thread, grey aphids in the heart, and yellow V shapes on the leaf edge.', 7, 5)],
    'leafy_greens' => [$lime, $plant, $feed(18), $feed(32, '-2'), $scout(['bt', 'soap', 'chlorantraniliprole'], 'Look for holes and for aphids under the leaves. Use Bt or soap first, because you pick every week.', 7, 5)],
    'potatoes' => [$lime, $plant, $feed(28), ['blight', 'Protect against late blight', ['mancozeb'], ['day' => 25, 'every' => 7], 'do', 'Late blight kills the leaves in days, then rots the potatoes in the ground.', []], $scout(['metalaxyl', 'difenoconazole', 'chlorantraniliprole', 'acetamiprid'], 'Look for wet dark spots with white fluff below, and for tunnels of tuber moth.')],
    'peppers' => [$lime, $plant, $feed(28), $feed(45, '-2'), $feed(60, '-3'), ['spot', 'Protect against bacterial spot', ['copper'], ['day' => 14, 'every' => 14], 'do', 'Spots make fruit unsaleable, and there is no cure.', []], $scout(['acetamiprid', 'abamectin', 'chlorantraniliprole', 'sulphur'], 'Look for curled tips, thrips in flowers, fine webs and holes in fruit.')],
    'butternut' => [$lime, $plant, $feed(24), $feed(42, '-2'), ['mildew', 'Protect against downy mildew', ['mancozeb'], ['day' => 28, 'every' => 14], 'do', 'Leaves shade the fruit. Without them it burns and stays small.', []], $check('fly', 'Check for fruit fly', ['fruit-fly'], ['day' => 40, 'every' => 7], 'One sting rots the whole fruit.', 'Look for small stings on young fruit and for flies in the trap.'), $scout(['sulphur', 'acetamiprid', 'metalaxyl'], 'Look for white powder, aphids and yellow corners on the leaves.')],
    'peas' => [$lime, ['inoculant', 'Treat the seed with inoculant', ['inoculant'], ['day' => 0], 'do', 'The bacteria make nitrogen from the air.', []], $plant, $feed(21), $scout(['sulphur', 'chlorantraniliprole', 'soap'], 'Look for white powder, aphids on the tips, and holes in pods.')],

    // ---- Fruits ------------------------------------------------------------------
    'apples' => [['feed', 'Feed the trees', ['tree-feed'], ['month' => [8]], 'do', 'Food stored now becomes blossom and fruit.', []], ['feed-2', 'Feed the trees after harvest', ['tree-compost'], ['month' => [3]], 'do', 'Trees build next year\'s buds after the harvest.', []], ['oil', 'Winter oil against scale and mite eggs', ['mineral-oil'], ['month' => [7]], 'do', 'One spray on bare wood saves several in summer.', []], ['scab', 'Protect against scab', ['mancozeb'], ['day' => 0, 'every' => 14, 'month' => [9, 10, 11]], 'do', 'Scabby fruit is sold for juice.', []], $orchard(['chlorantraniliprole', 'sulphur', 'abamectin'], 'Look for entry holes in fruit, white powder on shoots, and fine webs.', [10, 11, 12, 1, 2])],
    'avocado' => [['feed', 'Feed the trees', ['tree-feed'], ['month' => [2, 11]], 'do', 'Trees that carry fruit need food twice a year.', []], ['compost', 'Mulch and compost', ['tree-compost'], ['month' => [6]], 'do', 'Healthy soil keeps root rot away.', []], ['root', 'Protect against root rot', ['phosphonate'], ['month' => [3, 12]], 'do', 'Root rot is the biggest killer of avocado trees.', []], ['spot', 'Protect fruit against black spot', ['copper'], ['day' => 0, 'every' => 28, 'month' => [11, 12, 1, 2]], 'do', 'Spotted fruit cannot be exported.', []], $orchard(['chlorantraniliprole', 'fruit-fly', 'soap'], 'Look for stings, caterpillars between touching fruit, and small pale leaves.', [9, 10, 11, 12, 1, 2, 3])],
    'citrus' => [['feed', 'Feed the trees', ['tree-feed'], ['month' => [8]], 'do', 'Food before blossom sets more fruit.', []], ['compost', 'Compost and zinc feed', ['tree-compost'], ['month' => [2]], 'do', 'Yellow leaves with green veins mean zinc is short.', []], ['spot', 'Protect against black spot and scab', ['copper'], ['day' => 0, 'every' => 28, 'month' => [10, 11, 12, 1]], 'do', 'Fruit is marked in these months, though you see it only at harvest.', []], $check('fly', 'Check fruit fly traps', ['fruit-fly'], ['day' => 0, 'every' => 7, 'month' => [2, 3, 4, 5, 6, 7]], 'Stung fruit rots in the box.', 'Count the flies in each trap and pick up all fallen fruit.'), $orchard(['mineral-oil', 'acetamiprid', 'chlorantraniliprole'], 'Look for scale on stems, curled new leaves, and small jumping insects. Yellow, uneven fruit on one branch may be greening: scan it.', [8, 9, 10, 11, 12, 1, 2, 3])],
    'mango' => [['feed', 'Feed the trees after harvest', ['tree-feed'], ['month' => [3]], 'do', 'The tree builds next year\'s flowers now.', []], ['mildew', 'Protect flowers against powdery mildew', ['sulphur'], ['day' => 0, 'every' => 14, 'month' => [6, 7, 8]], 'do', 'White mildew on the flowers means no fruit.', []], ['spot', 'Protect fruit against anthracnose and black spot', ['copper'], ['day' => 0, 'every' => 21, 'month' => [10, 11, 12]], 'do', 'Rain spreads it, and fruit turns black when it ripens.', []], $check('fly', 'Check fruit fly traps', ['fruit-fly'], ['day' => 0, 'every' => 7, 'month' => [10, 11, 12, 1, 2]], 'Stung fruit is full of maggots by market day.', 'Count the flies in each trap and pick up all fallen fruit.'), $orchard(['mineral-oil', 'soap', 'difenoconazole'], 'Look for scale, mealybug and seed weevil marks.', [8, 9, 10, 11, 12], 14)],
    'banana' => [['feed', 'Feed each plant', ['nitrogen'], ['day' => 14, 'every' => 30, 'month' => [9, 10, 11, 12, 1, 2, 3, 4]], 'do', 'Bananas are hungry. A little every month gives heavy bunches.', []], ['compost', 'Mulch and compost', ['tree-compost'], ['month' => [8]], 'do', 'Mulch keeps the shallow roots cool and wet.', []], ['sigatoka', 'Protect against leaf spot (Sigatoka)', ['mancozeb'], ['day' => 0, 'every' => 21, 'month' => [12, 1, 2, 3]], 'do', 'A bunch needs 8 healthy leaves to fill.', []], $orchard([], 'Cut off dead leaves and extra suckers. Leave one mother, one daughter and one granddaughter. Look for weevil holes at the base, and for yellow leaves that hang: dig out and burn a plant with wilt.', range(1, 12), 30)],
    'blueberry' => [['feed', 'Feed the bushes', ['tree-feed'], ['month' => [8, 10, 12, 2]], 'do', 'Small amounts often. Blueberries burn easily.', []], ['mould', 'Protect flowers against grey mould', ['copper'], ['day' => 0, 'every' => 14, 'month' => [7, 8]], 'do', 'Grey mould on the flower becomes rot in the punnet.', []], $check('ph', 'Test the pH of the soil and water', [], ['day' => 7, 'every' => 60], 'Blueberries starve above pH 5.5.', 'Test soil and water. Aim for 4.5 to 5.2. If it is higher, ask our team with a ticket before you add acid.'), $orchard(['soap', 'bt', 'fruit-fly'], 'Look for aphids, caterpillars and soft fruit.', [7, 8, 9, 10, 11, 12], 7)],
    'macadamia' => [['feed', 'Feed the trees', ['tree-feed'], ['month' => [8, 2]], 'do', 'Food before flowering and while nuts fill.', []], ['compost', 'Mulch and compost', ['tree-compost'], ['month' => [6]], 'do', 'Macadamia roots are shallow and need cover.', []], ['root', 'Protect against root rot', ['phosphonate'], ['month' => [3]], 'do', 'Trees decline slowly, and you see it too late.', []], $orchard(['acetamiprid', 'chlorantraniliprole'], 'Shake branches over a sheet at sunrise: treat if you find stink bugs on 1 tree in 3. Look for holes in green nuts.', [10, 11, 12, 1, 2])],
    'strawberry' => [$plant, ['feed', 'Top-dress lightly', ['nitrogen'], ['day' => 30, 'every' => 30], 'do', 'Too much gives leaves and soft fruit, so keep to this amount.', []], ['mould', 'Protect against leaf spot and mould', ['copper'], ['day' => 21, 'every' => 21], 'do', 'Wet leaves and fruit rot quickly.', []], $scout(['abamectin', 'soap', 'bt', 'sulphur'], 'Look under old leaves for fine webs and red mites, and for slugs at night. Take out every rotten fruit.', 14, 5)],
];
