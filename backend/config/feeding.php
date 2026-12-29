<?php

/*
| Feeding guides: what, how much and when, for each kind of animal.
|
| share  : default part of the herd in this stage (%), so "100 cows" gives an answer at once
| weight : typical live weight in kg
| feeds  : [feed key, kg per head per day in the green season, in the dry season]
| water  : litres per head per day
| basis  : 'sourced' = figures come from the listed source; 'typical' = usual planning
|          figure that still needs a local livestock officer's check
|
| Prices are examples for planning. The farmer types in their own.
*/

$f = fn ($name, $price, $own = false) => compact('name', 'price', 'own');

return [
    'feeds' => [
        'veld' => $f('Grazing (veld or pasture)', 0, true),
        'browse' => $f('Browse and grazing', 0, true),
        'green' => $f('Fresh cut fodder (Napier, green maize, grass)', 0.02, true),
        'hay' => $f('Hay or treated maize stover', 0.08, true),
        'dairy_meal' => $f('Dairy meal, 16 to 18% protein', 0.42),
        'calf_meal' => $f('Calf meal or pellets, 18% protein', 0.55),
        'milk' => $f('Whole milk or milk replacer (litres)', 0.55, true),
        'beef_lick' => $f('Dry-season protein lick or cubes', 0.45),
        'mineral' => $f('Salt and phosphate mineral lick', 0.70),
        'fattening' => $f('Pen-fattening mix, 12 to 13% protein', 0.30),
        'goat_mix' => $f('Goat and sheep supplement, 16 to 18% protein', 0.40),
        'pods' => $f('Crushed browse pods or legume hay', 0.05, true),
        'sow_meal' => $f('Sow and boar meal', 0.48),
        'creep' => $f('Pig creep or weaner feed', 0.75),
        'pig_grower' => $f('Pig grower meal', 0.50),
        'pig_finisher' => $f('Pig finisher meal', 0.46),
        'rabbit' => $f('Rabbit pellets', 0.55),
        'bstart' => $f('Broiler starter', 0.64),
        'bgrow' => $f('Broiler grower', 0.60),
        'bfin' => $f('Broiler finisher', 0.57),
        'chick' => $f('Chick starter mash', 0.58),
        'pullet' => $f('Pullet or free-range grower mash', 0.48),
        'layer' => $f('Layer mash', 0.50),
        'turkey_start' => $f('Turkey starter', 0.70),
        'turkey_grow' => $f('Turkey grower and finisher', 0.60),
        'fish' => $f('Floating tilapia pellets, 28 to 32% protein', 0.95),
    ],

    'guides' => [
        'dairy' => [
            'ask' => 'milk',
            'times' => [['05:30', 'Morning: half the dairy meal in the parlour, then fodder'], ['12:00', 'Midday: fodder and clean water'], ['16:30', 'Afternoon: the other half of the dairy meal, then fodder for the night']],
            'stages' => [
                'milking' => ['name' => 'Cows in milk', 'share' => 60, 'weight' => 450, 'basis' => 'sourced', 'feeds' => [['green', 60, 35], ['hay', 0, 5], ['dairy_meal', 'milk', 'milk'], ['mineral', 0.1, 0.1]], 'why' => 'Fodder fills her and keeps the rumen healthy. Dairy meal pays only for milk above the first 5 litres. Raise it slowly after calving and watch if the milk follows.'],
                'dry' => ['name' => 'Dry cows, last 2 months before calving', 'share' => 15, 'weight' => 450, 'basis' => 'sourced', 'feeds' => [['green', 50, 30], ['hay', 0, 4], ['dairy_meal', 1.7, 1.7]], 'why' => 'Rest her for 45 to 60 days. No meal for the first two weeks, then 0.5 kg a day at 6 weeks before calving, rising by 0.5 kg each week to 3 or 4 kg in the last week. The daily figure here is the average. Stop the mineral lick from 14 to 7 days before calving, then start again.'],
                'heifers' => ['name' => 'Heifers, 6 to 18 months', 'share' => 15, 'weight' => 220, 'basis' => 'typical', 'feeds' => [['green', 25, 15], ['hay', 0, 3], ['dairy_meal', 0, 1], ['mineral', 0.05, 0.05]], 'why' => 'Good green fodder is enough. Add meal when fodder is poor, so that she is big enough to serve at about 18 months.'],
                'calves' => ['name' => 'Calves, birth to weaning at 15 weeks', 'share' => 10, 'weight' => 60, 'basis' => 'sourced', 'feeds' => [['milk', 4, 4], ['calf_meal', 0.9, 0.9], ['hay', 0.3, 0.3]], 'why' => 'Colostrum as soon as it can stand and as much as possible for 4 days. Then 4 litres a day in week 1, 5 litres in weeks 2 to 8, 4 in week 9, 3 in weeks 10 and 11, 2 in weeks 12 and 13, then none. The daily figure here is the average.'],
            ],
            'never' => ['Change feed over 7 to 14 days. A sudden load of meal can kill a cow through acidosis.', 'Do not feed urea to dairy cows without a livestock officer\'s advice.', 'Never feed mouldy feed. The poison can pass into the milk.', 'If meal goes above 14 kg a day for one cow, stop and get advice.'],
            'save' => 'Grow Napier or a legume such as lucerne or velvet bean. Cut Napier at about 1 metre: it feeds better than tall, stemmy grass.',
            'mixes' => ['dairy_meal'],
            'sources' => [['ILRI and KDDP: Feeding dairy cattle', 'https://cgspace.cgiar.org/server/api/core/bitstreams/d225bcbc-c7d8-42aa-8b23-3b50120dd6e6/content']],
        ],
        'beef' => [
            'times' => [['06:00', 'Let the herd out early to graze. Check every animal at the gate'], ['12:00', 'Water. Cattle should reach water at least once a day'], ['16:00', 'Lick or supplement at the kraal, with enough trough space for all']],
            'stages' => [
                'cows' => ['name' => 'Breeding cows', 'share' => 55, 'weight' => 400, 'basis' => 'sourced', 'feeds' => [['veld', 10, 7], ['hay', 0, 3], ['beef_lick', 0, 0.5], ['mineral', 0.05, 0]], 'why' => 'Green veld feeds a cow well. In the dry season the grass has almost no protein, so half a kilogram of protein lick a day helps her use the dry grass and hold her weight for calving.'],
                'weaners' => ['name' => 'Weaners and heifers', 'share' => 30, 'weight' => 200, 'basis' => 'typical', 'feeds' => [['veld', 5, 3.5], ['hay', 0, 1.5], ['beef_lick', 0, 0.5], ['mineral', 0.03, 0]], 'why' => 'A young animal that loses weight in its first winter takes months to catch up. Give them the best grazing first.'],
                'finishing' => ['name' => 'Steers in the fattening pen, about 90 days', 'share' => 12, 'weight' => 350, 'basis' => 'typical', 'feeds' => [['fattening', 9.5, 9.5]], 'why' => 'Feed about 2.7% of live weight. Take 14 days to move from hay to the full mix. Weigh every two weeks and sell when the gain no longer pays for the feed.'],
                'bulls' => ['name' => 'Bulls', 'share' => 3, 'weight' => 600, 'basis' => 'typical', 'feeds' => [['veld', 14, 10], ['hay', 0, 4], ['beef_lick', 0, 0.7], ['mineral', 0.05, 0]], 'why' => 'Build him up for two months before mating starts. A thin bull gives empty cows.'],
            ],
            'never' => ['Urea licks can kill within an hour. Buy a ready-made lick, follow its label, keep rain off it and never give it to hungry animals, calves, goats or donkeys.', 'Never put hungry cattle straight onto grain or a full fattening mix.', 'Never feed chicken litter or animal by-products to cattle.'],
            'save' => 'Cut hay in February and March while the grass is still green. Store maize stover and groundnut tops under a roof for August to October, the hungry months.',
            'mixes' => ['beef_lick', 'fattening'],
            'sources' => [['FAO: Dry-season feeding of cattle in Central and Southern Africa', 'https://www.fao.org/4/AC152E/AC152E09.htm']],
        ],
        'goats' => [
            'times' => [['08:00', 'Out to browse once the dew has dried'], ['13:00', 'Clean water'], ['16:30', 'Supplement in the pen, then lock them in safely']],
            'stages' => [
                'does' => ['name' => 'Does, dry or early pregnant', 'share' => 40, 'weight' => 35, 'basis' => 'typical', 'feeds' => [['browse', 1.1, 0.8], ['pods', 0, 0.2], ['mineral', 0.01, 0.01]], 'why' => 'Goats spend most of their feeding time browsing. Leaves and pods feed them better than grass.'],
                'nursing' => ['name' => 'Does near kidding or feeding kids', 'share' => 25, 'weight' => 35, 'basis' => 'sourced', 'feeds' => [['browse', 1.3, 0.9], ['pods', 0, 0.2], ['goat_mix', 0.2, 0.3], ['mineral', 0.01, 0.01]], 'why' => 'In trials in south-western Zimbabwe, 200 g of pods a day around kidding meant fewer dead kids and faster growth.'],
                'kids' => ['name' => 'Kids and growing goats', 'share' => 32, 'weight' => 15, 'basis' => 'typical', 'feeds' => [['browse', 0.5, 0.4], ['goat_mix', 0.1, 0.15]], 'why' => 'Give kids their own small feeder that adults cannot reach.'],
                'bucks' => ['name' => 'Bucks', 'share' => 3, 'weight' => 50, 'basis' => 'typical', 'feeds' => [['browse', 1.6, 1.2], ['goat_mix', 0, 0.2], ['mineral', 0.01, 0.01]], 'why' => 'Add a little supplement for six weeks before and during mating.'],
            ],
            'never' => ['Never give goats a cattle urea lick.', 'Do not let goats gorge on maize grain: it can kill overnight.', 'Do not graze wet, short grass early in the morning. That is where worms wait.'],
            'save' => 'Collect acacia pods in the dry season and store them dry. Crush them before feeding.',
            'mixes' => ['goat_mix'],
            'sources' => [['DFID/Matopos: Browse pods as a dry-season supplement for goats', 'https://www.gov.uk/research-for-development-outputs/use-of-local-browse-tree-pods-as-dry-season-supplement-for-goats-in-the-south-western-region-of-zimbabwe']],
        ],
        'sheep' => [
            'times' => [['08:00', 'Out to graze once the dew has dried'], ['13:00', 'Clean water and shade'], ['16:30', 'Supplement in the pen']],
            'stages' => [
                'ewes' => ['name' => 'Ewes, dry or early pregnant', 'share' => 40, 'weight' => 40, 'basis' => 'typical', 'feeds' => [['veld', 1.2, 0.8], ['hay', 0, 0.3], ['pods', 0, 0.15], ['mineral', 0.01, 0.01]], 'why' => 'Sheep are grazers and do well on short, leafy grass.'],
                'nursing' => ['name' => 'Ewes near lambing or feeding lambs', 'share' => 25, 'weight' => 40, 'basis' => 'typical', 'feeds' => [['veld', 1.4, 1.0], ['hay', 0, 0.4], ['goat_mix', 0.2, 0.3], ['mineral', 0.01, 0.01]], 'why' => 'Most of a lamb\'s growth happens in the last six weeks before birth, so feed the ewe then.'],
                'lambs' => ['name' => 'Lambs and growing sheep', 'share' => 32, 'weight' => 18, 'basis' => 'typical', 'feeds' => [['veld', 0.6, 0.45], ['goat_mix', 0.1, 0.15]], 'why' => 'A separate small feeder lets lambs eat without being pushed away.'],
                'rams' => ['name' => 'Rams', 'share' => 3, 'weight' => 60, 'basis' => 'typical', 'feeds' => [['veld', 1.8, 1.3], ['goat_mix', 0, 0.25], ['mineral', 0.01, 0.01]], 'why' => 'Feed him up for six weeks before mating.'],
            ],
            'never' => ['Never give sheep a mineral lick, pig feed or poultry feed with added copper. Copper poisons sheep.', 'Never give sheep a cattle urea lick.', 'Change feed slowly, over at least 10 days.'],
            'save' => 'Let sheep clean up harvested legume fields, after checking there is no spilled grain.',
            'mixes' => ['goat_mix'], 'sources' => [],
        ],
        'pigs' => [
            'times' => [['07:00', 'First half of the feed. Watch who does not come to eat'], ['12:00', 'Check drinkers and cool the pigs in hot weather'], ['16:00', 'Second half of the feed']],
            'stages' => [
                'sows' => ['name' => 'Pregnant and dry sows', 'share' => 8, 'weight' => 180, 'basis' => 'sourced', 'feeds' => [['sow_meal', 2.2, 2.2]], 'why' => 'Too much feed makes a fat sow with hard births and crushed piglets.'],
                'nursing' => ['name' => 'Sows feeding a litter (10 piglets)', 'share' => 2, 'weight' => 180, 'basis' => 'sourced', 'feeds' => [['sow_meal', 6, 6]], 'why' => '2 kg for her and 0.4 kg for every piglet. Build up to this over the first week after farrowing.'],
                'weaners' => ['name' => 'Weaners, 7 to 25 kg', 'share' => 25, 'weight' => 15, 'basis' => 'sourced', 'feeds' => [['creep', 0.6, 0.6]], 'why' => 'Little and often, always fresh. Keep them warm and dry.'],
                'growers' => ['name' => 'Growers, 25 to 60 kg', 'share' => 35, 'weight' => 42, 'basis' => 'sourced', 'feeds' => [['pig_grower', 1.6, 1.6]], 'why' => 'This is the cheapest weight a pig ever gains. Do not hold back feed here.'],
                'finishers' => ['name' => 'Finishers, 60 to 95 kg', 'share' => 29, 'weight' => 78, 'basis' => 'sourced', 'feeds' => [['pig_finisher', 2.5, 2.5]], 'why' => 'Weigh every two weeks. After market weight, extra feed turns into fat that buyers pay less for.'],
                'boars' => ['name' => 'Boars', 'share' => 1, 'weight' => 200, 'basis' => 'typical', 'feeds' => [['sow_meal', 2.3, 2.3]], 'why' => 'Keep him fit, not fat.'],
            ],
            'never' => ['Never feed kitchen waste with meat in it. It spreads African swine fever, which has no cure.', 'Never let pigs run out of water: salt poisoning follows quickly.', 'Never feed cotton seed or mouldy maize to sows.'],
            'save' => 'Sweet potato vines, pumpkins and vegetable leaves can replace part of a sow\'s meal. Growing pigs still need the full protein ration.',
            'mixes' => ['pig_grower'],
            'sources' => [['North West Province: Pig management and nutrition', 'https://dard.nwpg.gov.za/wp-content/uploads/2022/10/Pig-management-and-nutrition.pdf'], ['Farmers Weekly UK: Pig feeding and rations', 'https://www.fwi.co.uk/livestock/livestock-feed-nutrition/4-step-guide-pig-feeding-rations']],
        ],
        'rabbits' => [
            'times' => [['07:00', 'Fresh water, hay and half the pellets'], ['17:00', 'The larger feed: rabbits eat most at night']],
            'stages' => [
                'adults' => ['name' => 'Bucks and resting does', 'share' => 15, 'weight' => 4, 'basis' => 'sourced', 'feeds' => [['rabbit', 0.11, 0.11], ['hay', 0.08, 0.08]], 'why' => 'Limit pellets, or adults get fat and stop breeding.'],
                'nursing' => ['name' => 'Does feeding kits', 'share' => 15, 'weight' => 4, 'basis' => 'sourced', 'feeds' => [['rabbit', 0.23, 0.23], ['hay', 0.08, 0.08]], 'why' => 'Let a nursing doe and her litter eat as much as they want.'],
                'growers' => ['name' => 'Growing rabbits, 5 to 12 weeks', 'share' => 70, 'weight' => 1.6, 'basis' => 'sourced', 'feeds' => [['rabbit', 0.12, 0.12], ['hay', 0.04, 0.04]], 'why' => 'Weaning is the danger time. Keep the same pellets for two weeks after weaning.'],
            ],
            'never' => ['Never feed wet, hot or mouldy greens. They cause bloat.', 'Never change pellets suddenly.', 'Never feed potato leaves, tomato leaves or avocado.'],
            'save' => 'Wilted sweet potato vines, blackjack and hay can replace some pellets for adults.',
            'mixes' => [], 'sources' => [['Michigan State University: Rabbit feeds and feeding', 'https://www.canr.msu.edu/resources/rabbit_tracks_feeds_and_feeding']],
        ],
        'broilers' => [
            'phases' => true, 'unit_note' => 'All birds move through every phase.',
            'times' => [['06:00', 'Fill feeders and wash drinkers'], ['12:00', 'Stir feeders, top up, change warm water'], ['18:00', 'Top up for the night and check the heat']],
            'stages' => [
                'w1' => ['name' => 'Days 1 to 14', 'days' => 14, 'weight' => 0.25, 'basis' => 'sourced', 'feeds' => [['bstart', 0.0315, 0.0315]], 'why' => 'Chicks must eat and drink in the first hours. Feel their crops on day 1: nearly all should be full and soft.'],
                'w3' => ['name' => 'Days 15 to 28', 'days' => 14, 'weight' => 1.0, 'basis' => 'sourced', 'feeds' => [['bgrow', 0.094, 0.094]], 'why' => 'Change feed over 3 days by mixing old with new.'],
                'w5' => ['name' => 'Days 29 to 42', 'days' => 14, 'weight' => 1.9, 'basis' => 'sourced', 'feeds' => [['bfin', 0.145, 0.145]], 'why' => 'Most of your money is eaten here. Weigh every few days and use "Sell now or wait".'],
            ],
            'never' => ['Never let feeders stand empty in the first three weeks.', 'Never sell or eat birds inside a medicine\'s withdrawal period.', 'Never feed mouldy maize. It ruins the liver and growth.'],
            'save' => 'Raise feeders to the height of the birds\' backs. Spilled feed is often the biggest waste on the farm.',
            'mixes' => [], 'sources' => [['Landbouweekblad: broiler feed per bird', 'https://www.pressreader.com/south-africa/landbouweekblad/20211021/283931705931438'], ['ProAgri Zambia 51: broiler programme', 'https://issuu.com/marlien49/docs/proagri_zambia_issue_051/11']],
        ],
        'layers' => [
            'ages' => ['chicks' => 0, 'pullets' => 42, 'laying' => 126], // stage => first day
            'times' => [['06:00', 'Feed, fresh water and first egg collection'], ['11:00', 'Second egg collection. Stir the feed'], ['16:00', 'Main feed: hens build the shell at night']],
            'stages' => [
                'chicks' => ['name' => 'Chicks, 0 to 6 weeks', 'share' => 0, 'weight' => 0.3, 'basis' => 'sourced', 'feeds' => [['chick', 0.028, 0.028]], 'why' => 'Good early growth decides how well she lays a year later.'],
                'pullets' => ['name' => 'Growing pullets, 7 to 17 weeks', 'share' => 0, 'weight' => 1.0, 'basis' => 'sourced', 'feeds' => [['pullet', 0.06, 0.06]], 'why' => 'Weigh 50 birds every week and keep them close to the breed guide.'],
                'laying' => ['name' => 'Laying hens, from 18 weeks', 'share' => 100, 'weight' => 1.8, 'basis' => 'sourced', 'feeds' => [['layer', 0.115, 0.115]], 'why' => 'Less than about 110 g a day soon shows as fewer and smaller eggs.'],
            ],
            'never' => ['Never give layer mash to chicks or growers: the calcium damages their kidneys.', 'Never let hens go without water. A few hours can cost weeks of eggs.', 'Never change the feed or lights suddenly while they lay.'],
            'save' => 'Buy feed for no more than four weeks at a time and cull hens that have stopped laying.',
            'mixes' => [], 'sources' => [['Poultry Hub Australia: Nutrient needs of laying hens', 'https://www.poultryhub.org/all-about-poultry/nutrition/nutrient-requirements-of-egg-laying-chickens'], ['Hy-Line Brown guide', 'https://www.hyline.com/filesimages/Hy-Line-Products/Hy-Line-Product-PDFs/Brown/Brown Alt/BRN ALT COM ENG.pdf']],
        ],
        'roadrunners' => [
            'ages' => ['chicks' => 0, 'growers' => 56, 'adults' => 140],
            'times' => [['06:30', 'A little feed and clean water, then let them out'], ['17:00', 'Main feed in the house, so they come home and are counted']],
            'stages' => [
                'chicks' => ['name' => 'Chicks, 0 to 8 weeks', 'share' => 40, 'weight' => 0.35, 'basis' => 'typical', 'feeds' => [['chick', 0.032, 0.032]], 'why' => 'Most losses happen here. Keep chicks warm, dry and closed in from hawks and rats.'],
                'growers' => ['name' => 'Growers, 9 to 20 weeks', 'share' => 40, 'weight' => 1.2, 'basis' => 'typical', 'feeds' => [['pullet', 0.065, 0.075]], 'why' => 'They find some food on the range. In the dry season there are fewer insects and seeds, so feed more.'],
                'adults' => ['name' => 'Breeding hens and cocks', 'share' => 20, 'weight' => 2, 'basis' => 'typical', 'feeds' => [['pullet', 0.07, 0.09]], 'why' => 'Give laying hens crushed shell or limestone in a separate dish.'],
            ],
            'never' => ['Never give layer mash to chicks.', 'Never leave salty food or mouldy grain where chickens can reach it.'],
            'save' => 'Sorghum, sunflower, kitchen greens and home-grown termites or maggots cut the feed bill.',
            'mixes' => [], 'sources' => [],
        ],
        'turkeys' => [
            'ages' => ['poults' => 0, 'growers' => 56],
            'times' => [['06:30', 'Feed and clean water'], ['12:00', 'Greens and a water check'], ['17:00', 'Main feed']],
            'stages' => [
                'poults' => ['name' => 'Poults, 0 to 8 weeks', 'share' => 40, 'weight' => 1.2, 'basis' => 'typical', 'feeds' => [['turkey_start', 0.09, 0.09]], 'why' => 'Poults can starve beside full feeders. Dip their beaks and use bright feeders.'],
                'growers' => ['name' => 'Growers, 9 to 20 weeks', 'share' => 60, 'weight' => 6, 'basis' => 'typical', 'feeds' => [['turkey_grow', 0.3, 0.3]], 'why' => 'Move to a lower protein feed in steps as they grow.'],
            ],
            'never' => ['Never keep turkeys with chickens: blackhead disease passes to turkeys.', 'Never feed poults low-protein chicken feed.'],
            'save' => 'Turkeys eat a lot of greens. Rape and lucerne help the feed go further.',
            'mixes' => [], 'sources' => [],
        ],
        'fish' => [
            'ask' => 'fish',
            'times' => [['09:00', 'First feed, once the sun has warmed the water'], ['15:00', 'Second feed, before evening. Stop when they lose interest']],
            'stages' => [
                'pond' => ['name' => 'Fish in the pond', 'share' => 100, 'weight' => 0.1, 'basis' => 'sourced', 'feeds' => [['fish', 'fish', 'fish']], 'why' => 'The amount is a percentage of the total weight of fish. Net 30 fish each month, weigh them and enter the new weight here.'],
            ],
            'never' => ['If fish gasp at the surface at dawn, do not feed. The water is short of oxygen.', 'Never feed more than they finish in 15 minutes. Rotting feed kills fish.', 'Stop feeding the day before harvest or transport.'],
            'save' => 'A fertilised, green pond grows natural food. You should lose sight of a white plate at 25 to 35 cm deep.',
            'mixes' => [], 'sources' => [['FAO: Tilapia feeding table 24, ponds', 'https://www.fao.org/fileadmin/user_upload/affris/img/Niletilapia_table/table_24.pdf']],
        ],
    ],

    // Home mixes, kg in every 100 kg. Protein is worked out from config/feeds.php.
    'mixes' => [
        'dairy_meal' => ['name' => 'Home-mixed dairy meal', 'parts' => ['Maize' => 55, 'Wheat bran' => 20, 'Cottonseed cake' => 15, 'Soya bean meal' => 7, 'Dairy mineral premix' => 2, 'Salt' => 1]],
        'beef_lick' => ['name' => 'Dry-season protein lick without urea', 'parts' => ['Cottonseed cake' => 50, 'Maize' => 28, 'Salt' => 15, 'Mono-calcium phosphate' => 7]],
        'fattening' => ['name' => 'Pen-fattening mix', 'parts' => ['Maize' => 52, 'Milled hay or stover' => 29, 'Cottonseed cake' => 17, 'Limestone flour' => 1, 'Salt' => 1]],
        'goat_mix' => ['name' => 'Goat and sheep supplement', 'parts' => ['Maize' => 46, 'Wheat bran' => 30, 'Soya bean meal' => 21, 'Sheep-safe mineral premix (no copper)' => 2, 'Salt' => 1]],
        'pig_grower' => ['name' => 'Pig grower meal', 'parts' => ['Maize' => 67, 'Soya bean meal' => 23, 'Wheat bran' => 7, 'Limestone flour' => 1, 'Mono-calcium phosphate' => 1, 'Pig vitamin and mineral premix' => 0.5, 'Salt' => 0.5]],
    ],
    'mix_steps' => ['Weigh every ingredient. Do not measure by the bucket.', 'Reject anything mouldy, wet or bad smelling.', 'Mix salt, premix and minerals with 5 kg of maize first, so that they spread evenly.', 'Add the rest and turn the heap at least five times on a clean, dry floor.', 'Bag it, write the date on it, keep it off the ground and use it within four weeks.'],
];
