<?php

/*
| The public pages about what is inside. They explain each tool and show one small
| example. The tools themselves open only after signing in.
|
| {feeding}, {farming} and {tools} are replaced with how many we have today.
*/

return [
    'feeding' => [
        'path' => '/feeding', 'open' => '/admin/feeding', 'icon' => 'wheat', 'name' => 'Feeding guides', 'tone' => 'lime', 'image' => 'chickens',
        'alt' => 'A flock of hens, a rooster and a chick',
        'title' => 'Know what to feed, how much and when',
        'lead' => 'Feed is the biggest cost on most livestock farms. Tell us how many animals you have, and get a plan for your own herd or flock: the feed, the kilograms, the times of day and what it will cost this month.',
        'short' => 'What to feed, how much, when, and what it costs this month.',
        'gains' => [
            ['calendar', 'A plan for each age', 'Chicks, growers and hens do not eat the same thing. The plan changes as your animals grow, and tells you on which day to change feed.'],
            ['clock', 'Times of the day', 'Every feed and water round has a time. Save the plan, and your phone reminds you when it is due.'],
            ['wallet', 'The cost before you buy', 'Type in your local prices. You see the bags to buy and the money to put aside for the month.'],
            ['scan', 'Mix it yourself for less', 'For cattle, goats, sheep and pigs you also get home-mix recipes, with the share of each ingredient and the steps to mix them.'],
            ['drop', 'Water counted too', 'An animal that is short of water stops growing and stops laying. We show how many litres to carry each day.'],
            ['alert', 'What never to do', 'Some feeds harm the wrong animal. Each guide warns you before the mistake, and not after it.'],
        ],
        'steps' => [['Say what you keep', 'Choose the animal, and type how many you have at each age.'], ['Read your plan', 'See the feed, the kilograms, the water and the cost for your own numbers.'], ['Save it and follow it', 'Reminders arrive at feeding times. You tick them off as you go.']],
        'ask' => [
            ['Which animals are covered?', 'We have {feeding} guides today: dairy and beef cattle, goats, sheep, pigs, rabbits, broilers, layers, roadrunners, turkeys and fish.'],
            ['I only have ten chickens. Is it for me?', 'Yes. The plan works from your own number, whether that is ten or ten thousand.'],
            ['What if I cannot buy factory feed?', 'The guides for cattle, goats, sheep and pigs include mixes you can make yourself. There is also a recipe tool, to work out a mix from what you have in the store room.'],
        ],
    ],
    'seasons' => [
        'path' => '/seasons', 'open' => '/admin/season', 'icon' => 'calendar', 'name' => 'Farming year', 'tone' => 'ink', 'image' => 'cattle',
        'alt' => 'Five cattle of different breeds',
        'title' => 'Every month has its jobs. Never miss one again',
        'lead' => 'Planting, dipping, dosing, weaning, selling: each has its right time. The farming year shows what to do this month for exactly what you farm, and why it matters.',
        'short' => 'The jobs for each month, for exactly what you farm.',
        'gains' => [
            ['leaf', 'Only your own jobs', 'You see the jobs for the crops and animals you have, and not a long list made for somebody else.'],
            ['check', 'One tap to your job list', 'Add the whole month to your tasks. Each job gets its day, and your phone reminds you.'],
            ['rain', 'In step with the seasons', 'Main rains, cool dry months, hot dry months: the work follows how the year really goes in Zimbabwe.'],
            ['chat', 'The reason for each job', 'When you know why a job matters, it gets done. Each one comes with a short, plain reason.'],
            ['chart', 'Buying and selling too', 'It is not only field work. Buying day-old chicks, weaning, culling and selling have their months as well.'],
            ['flag', 'Look ahead', 'Open any month to see what is coming, and buy seed, dip and feed before the rush.'],
        ],
        'steps' => [['Tell us what you farm', 'Choose your crops and animals when you create your farm.'], ['Open the month', 'Read the jobs, each with its reason.'], ['Add them to your list', 'They join your daily plan with everything else that is due.']],
        'ask' => [
            ['Is it only for Zimbabwe?', 'The months follow the seasons of Zimbabwe, and suit neighbouring countries with the same rains. Your weather forecast and job list work anywhere.'],
            ['Does it know about the weather this week?', 'Yes, on your daily plan. When your package includes weather, jobs such as spraying move to a day that suits them.'],
            ['Can my workers see it?', 'Yes. Invite them to your farm, and they see the jobs without seeing your money.'],
        ],
    ],
    'builder' => [
        'path' => '/builder', 'open' => '/admin/builder', 'icon' => 'home', 'name' => 'Farm builder', 'tone' => 'leaf', 'image' => 'goats',
        'alt' => 'Six goats standing together',
        'title' => 'See it, cost it and plan it before you build it',
        'lead' => 'Type how many goats, hens or fish you want, or how much land you have. The farm builder draws the house, pond or field to scale, lists every material with its cost, and gives you the steps to build it.',
        'short' => 'Drawings to scale, materials with costs, and the steps to build.',
        'gains' => [
            ['scan', 'Drawn to scale', 'A clear drawing with measurements that you or your builder can work from.'],
            ['wallet', 'Every material costed', 'Poles, roofing, wire, cement, pipes. Change any price to what your hardware shop asks, and the total follows.'],
            ['heat', 'Healthy by design', 'Space for each animal, fresh air, shade and drainage are worked out for you, because crowded animals get sick.'],
            ['drop', 'Water and land', 'Know how much water a day and how much grazing or field you need before you buy the first animal.'],
            ['sprout', 'Start small, grow later', 'Choose a strong or a low-cost way to build, and see what each will cost you.'],
            ['truck', 'We can build it for you', 'Send us your plan, and our team comes back with a price. In some packages only.'],
        ],
        'steps' => [['Choose what to farm', 'There are designs for {farming} kinds of farming.'], ['Type your number', 'The drawing, the materials and the cost change as you type.'], ['Build it, or ask us to', 'Print the plan for your builder, or send it to our team.']],
        'ask' => [
            ['Are the prices exact?', 'They are examples for planning. Type in the prices from your own hardware shop, and the total becomes yours.'],
            ['Can it plan a garden or a field?', 'Yes. For crops and orchards you get the layout, the spacing, the plants to buy and the irrigation.'],
            ['Can I keep more than one design?', 'Yes. Save them, compare them and come back to them later.'],
        ],
    ],
    'calculators' => [
        'path' => '/calculators', 'open' => '/admin/tools', 'icon' => 'calc', 'name' => 'Calculators', 'tone' => 'soft', 'image' => 'farmers',
        'alt' => 'Two farmers, one with a hoe and one with a basket of vegetables',
        'title' => 'Hard questions, answered in a minute',
        'lead' => 'Sell today or wait a week? Can the farm carry this loan? How many days of water are left? {tools} small calculators give you a clear answer, with a sentence that says what to do.',
        'short' => 'Clear answers on selling, buying, water, feed and loans.',
        'gains' => [
            ['wallet', 'Sell at the right time', 'See what one more day on feed earns or costs, and whether a far market really pays after transport.'],
            ['drop', 'Water and power', 'Work out irrigation hours, days of water left in a dam, solar pump size and back-up for a power cut.'],
            ['scan', 'Weigh without a scale', 'Two measurements with a tape give you the live weight of your cattle.'],
            ['sprout', 'Seed and spray', 'Know how much seed to buy for your real spacing, and the exact dose for each knapsack.'],
            ['chart', 'Loans and prices', 'Test a loan against a bad season, and turn any input price into bags of maize.'],
            ['users', 'Fair to everyone', 'Set a piece-work rate that matches a fair day\'s pay, and share savings when neighbours buy together.'],
        ],
        'steps' => [['Pick your question', 'Each calculator answers one thing, and answers it well.'], ['Fill in what you know', 'Usual figures are filled in already. Change the ones you know.'], ['Read the advice', 'You get the numbers, and one sentence on what they mean.']],
        'ask' => [
            ['Do I need to be good at maths?', 'No. You type a few numbers, and the answer comes in plain words.'],
            ['Do they work without the internet?', 'The website needs a connection. The phone app keeps your farm records working offline.'],
            ['Can they use my own records?', 'As you keep records, your farm\'s own figures appear in your reports and advice, so that you guess less.'],
        ],
    ],
];
