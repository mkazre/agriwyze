<?php

/*
| Where the farm is, and what that means. Zimbabwe is divided into five natural regions
| by rainfall. A district often spans two, so the farmer can change ours in Settings.
| Farms elsewhere choose the description that fits.
*/

return [
    'zones' => [
        'I' => ['name' => 'Region I', 'rain' => 'More than 1,000 mm of rain, cool', 'mm' => 1100, 'best' => ['dairy', 'potatoes', 'apples', 'avocado', 'macadamia', 'blueberry', 'banana', 'peas', 'cabbage', 'maize'], 'hard' => ['cotton', 'sorghum'], 'advice' => 'Rain is good and evenings are cool. Fruit, tea, dairy, potatoes and vegetables pay best. Disease grows fast in wet leaves, so never skip a protective spray.'],
        'II' => ['name' => 'Region II', 'rain' => '700 to 1,000 mm of rain', 'mm' => 850, 'best' => ['maize', 'soybeans', 'tobacco', 'wheat', 'tomatoes', 'onions', 'cabbage', 'leafy_greens', 'potatoes', 'broilers', 'layers', 'dairy', 'pigs', 'blueberry', 'citrus', 'avocado', 'macadamia'], 'hard' => [], 'advice' => 'This is the best cropping land. Plant maize with the first good rains: each week of delay after early December costs grain. Winter crops need irrigation.'],
        'III' => ['name' => 'Region III', 'rain' => '650 to 800 mm of rain, with dry spells', 'mm' => 700, 'best' => ['groundnuts', 'soybeans', 'sorghum', 'cotton', 'beef', 'goats', 'sheep', 'layers', 'roadrunners', 'maize', 'onions'], 'hard' => ['potatoes', 'blueberry', 'apples'], 'advice' => 'Dry spells in January are normal. Choose short-season varieties, catch water between the rows, and keep livestock as your safety net.'],
        'IV' => ['name' => 'Region IV', 'rain' => '450 to 650 mm of rain, often with drought', 'mm' => 550, 'best' => ['goats', 'beef', 'sheep', 'sorghum', 'roadrunners', 'bees', 'groundnuts', 'cotton'], 'hard' => ['maize', 'soybeans', 'tobacco', 'potatoes', 'apples', 'blueberry', 'avocado', 'macadamia', 'wheat'], 'advice' => 'Livestock and small grains are safest. Maize without irrigation fails in about one year in three. Store hay by May: grazing ends early.'],
        'V' => ['name' => 'Region V', 'rain' => 'Less than 450 mm of rain, hot', 'mm' => 400, 'best' => ['goats', 'beef', 'bees', 'roadrunners', 'citrus', 'sorghum'], 'hard' => ['maize', 'soybeans', 'groundnuts', 'tobacco', 'cotton', 'potatoes', 'cabbage', 'apples', 'blueberry', 'avocado', 'macadamia', 'peas', 'dairy', 'wheat'], 'advice' => 'Goats and cattle do well where crops do not. Crops need irrigation. Heat kills birds and rabbits: shade and cool water matter more than feed.'],
    ],
    // Which region most of a district lies in. Matched on part of what the farmer typed.
    'districts' => [
        'I' => ['nyanga', 'mutasa', 'chimanimani', 'chipinge', 'vumba', 'honde', 'juliasdale'],
        'II' => ['harare', 'goromonzi', 'mazowe', 'marondera', 'murehwa', 'bindura', 'shamva', 'guruve', 'makonde', 'chinhoyi', 'zvimba', 'chegutu', 'seke', 'chitungwiza', 'hwedza', 'wedza', 'banket', 'concession', 'karoi', 'hurungwe', 'norton', 'macheke', 'ruwa', 'glendale', 'centenary', 'mvurwi', 'mutare', 'rusape', 'makoni', 'epworth', 'domboshava', 'mhangura', 'darwendale', 'beatrice', 'arcturus', 'mashonaland central', 'mashonaland east', 'mashonaland west'],
        'III' => ['gweru', 'kwekwe', 'shurugwi', 'chirumhanzu', 'mvuma', 'lalapanzi', 'kadoma', 'sanyati', 'mhondoro', 'gutu', 'gokwe', 'chikomba', 'chivhu', 'mutoko', 'uzumba', 'redcliff', 'manicaland', 'midlands'],
        'IV' => ['masvingo', 'zaka', 'bikita', 'chivi', 'bulawayo', 'umguza', 'nkayi', 'lupane', 'insiza', 'filabusi', 'zvishavane', 'bubi', 'inyathi', 'tsholotsho', 'mudzi', 'rushinga', 'matobo', 'umzingwane', 'esigodini', 'mberengwa', 'buhera', 'mount darwin', 'mt darwin', 'muzarabani', 'matabeleland north'],
        'V' => ['beitbridge', 'chiredzi', 'gwanda', 'plumtree', 'mangwe', 'bulilima', 'mwenezi', 'triangle', 'hippo valley', 'hwange', 'victoria falls', 'binga', 'kariba', 'mbire', 'kanyemba', 'matabeleland south'],
    ],
];
