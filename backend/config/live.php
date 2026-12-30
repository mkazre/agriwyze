<?php

/*
| Open data about the farm's own place: soil, satellite pictures, fires, food prices and exchange rates.
| None of it needs an account or a key. Your exact pin is never sent: soil and pictures are read from map
| files in squares of 10 to 15 km, and the choosing of the right spot is done here.
*/
return [
    'on' => (bool) env('LIVE_ON', true),
    // Hours before each kind is asked for again.
    'hours' => ['soil' => 24 * 365, 'field' => 48, 'fires' => 3, 'prices' => 24 * 5, 'rates' => 12],

    'soil' => [
        'url' => 'https://isdasoil.s3.amazonaws.com/soil_data/%1$s/%1$s.tif',
        // name => [file, how the stored number becomes a real one]
        'layers' => ['ph' => ['ph', 'tenth'], 'n' => ['nitrogen_total', 'log100'], 'p' => ['phosphorous_extractable', 'log'], 'k' => ['potassium_extractable', 'log'], 's' => ['sulphur_extractable', 'log'], 'zn' => ['zinc_extractable', 'log'],
            'mg' => ['magnesium_extractable', 'log'], 'oc' => ['carbon_organic', 'log'], 'clay' => ['clay_content', 'plain'], 'sand' => ['sand_content', 'plain'], 'depth' => ['bedrock_depth', 'plain'], 'texture' => ['texture_class', 'plain']],
        'textures' => [1 => 'Clay', 'Silty clay', 'Sandy clay', 'Clay loam', 'Silty clay loam', 'Sandy clay loam', 'Loam', 'Silt loam', 'Sandy loam', 'Silt', 'Loamy sand', 'Sand'],
        /*
        | Lime: tonnes a hectare, dug 20 cm deep, that lift the pH by one, for soil with up to this much clay;
        | and the most to give at once. From rates published for Zimbabwe: about 100 kg for each 0.1 pH on sand,
        | 120 on sandy loam and 200 on clay. A soil test always wins.
        */
        'lime' => [[10, 1.0, 1.5], [20, 1.2, 1.5], [35, 1.6, 2.0], [100, 2.0, 2.5]],
        // The pH (in water) each crop does best at. Others: 6.0. Blueberries want acid soil: lime harms them.
        'ph' => ['potatoes' => 5.5, 'tobacco' => 5.7, 'macadamia' => 5.6, 'strawberry' => 5.8, 'sugar_beans' => 6.0, 'soybeans' => 6.0, 'cabbage' => 6.3, 'onions' => 6.2, 'peas' => 6.2, 'cotton' => 6.0, 'blueberry' => 4.8],
        // key => [name, unit, low under, good from, what to do when it is low]
        'food' => [
            'n' => ['Nitrogen', 'g/kg', 1.0, 2.0, 'Give top dressing in two or three small amounts, not all at once. Rain washes nitrogen out of light soil.'],
            'p' => ['Phosphorus', 'ppm', 15, 30, 'Do not skip the planting fertiliser. Put it in the hole or row, a hand width from the seed, because phosphorus does not move in soil.'],
            'k' => ['Potassium', 'ppm', 80, 160, 'Choose a fertiliser with more potash for potatoes, tomatoes, bananas and tobacco. Dry manure brings potash too.'],
            's' => ['Sulphur', 'ppm', 8, 15, 'Choose a fertiliser with sulphur, such as ammonium sulphate or single superphosphate. Groundnuts, beans, onions and cabbage need it most.'],
            'mg' => ['Magnesium', 'ppm', 60, 120, 'If you lime, buy dolomitic lime. It brings magnesium as well.'],
            'zn' => ['Zinc', 'ppm', 1.0, 2.0, 'Maize and beans feel this first: pale stripes on young leaves. Ask for a planting fertiliser with zinc.'],
            'oc' => ['Living matter (carbon)', 'g/kg', 8, 15, 'Work in old manure or compost, about 1 kg on each square metre, and leave crop remains on the ground.'],
        ],
    ],

    'field' => [
        'search' => 'https://earth-search.aws.element84.com/v1/search',
        'days' => 120, 'keep' => 6, 'clear' => 0.7, 'min_ha' => 0.1, 'max_ha' => 400,
    ],

    'fires' => [
        'url' => 'https://firms.modaps.eosdis.nasa.gov/data/active_fire/%s_%s_24h.csv',
        'satellites' => ['noaa-20-viirs-c2/csv/J1_VIIRS_C2', 'noaa-21-viirs-c2/csv/J2_VIIRS_C2', 'suomi-npp-viirs-c2/csv/SUOMI_VIIRS_C2'],
        // file => [south, north, west, east]. The first that holds the farm is used.
        'regions' => ['Southern_Africa' => [-40, -5, 5, 60], 'Northern_and_Central_Africa' => [-5, 38, -26, 52], 'Europe' => [34, 72, -26, 40], 'South_Asia' => [5, 40, 52, 92], 'SouthEast_Asia' => [-10, 31, 92, 142],
            'Australia_NewZealand' => [-50, -10, 110, 180], 'South_America' => [-57, 13, -93, -32], 'Central_America' => [7, 33, -118, -59], 'USA_contiguous_and_Hawaii' => [17, 50, -161, -66]],
        'near' => 5, 'watch' => 15, 'far' => 50,
    ],

    'prices' => [
        'url' => 'https://data.humdata.org/api/3/action/package_show?id=wfp-food-prices-for-',
        'countries' => ['ZW' => 'zimbabwe', 'ZM' => 'zambia', 'MZ' => 'mozambique', 'MW' => 'malawi', 'NA' => 'namibia', 'LS' => 'lesotho', 'SZ' => 'eswatini', 'KE' => 'kenya', 'TZ' => 'united-republic-of-tanzania', 'UG' => 'uganda', 'RW' => 'rwanda',
            'ET' => 'ethiopia', 'NG' => 'nigeria', 'GH' => 'ghana', 'CD' => 'democratic-republic-of-the-congo', 'MG' => 'madagascar', 'ZA' => 'south-africa', 'AO' => 'angola'],
        // Money that lost its worth within the year: only prices asked in US dollars say anything about the season.
        'dollars_only' => ['ZW'],
        'months' => 18, // older prices are not shown
        // The food => what a farmer keeps or grows to sell it.
        'from' => ['/^maize/i' => ['maize'], '/^(beans|cowpeas)/i' => ['sugar_beans'], '/groundnut/i' => ['groundnuts'], '/^soy/i' => ['soybeans'], '/sorghum|millet/i' => ['sorghum'], '/^wheat/i' => ['wheat'], '/^egg/i' => ['layers', 'roadrunners'], '/^milk/i' => ['dairy'], '/chicken|poultry/i' => ['broilers', 'roadrunners'],
            '/beef|meat/i' => ['beef', 'goats', 'sheep'], '/goat/i' => ['goats'], '/pork/i' => ['pigs'], '/^fish/i' => ['fish'], '/tomato/i' => ['tomatoes'], '/onion/i' => ['onions'], '/^potato/i' => ['potatoes'], '/cabbage/i' => ['cabbage'], '/rape|leaves|leafy/i' => ['leafy_greens'], '/banana/i' => ['banana'], '/avocado/i' => ['avocado'], '/mango/i' => ['mango'], '/orange|citrus/i' => ['citrus']],
    ],

    'rates' => [
        'url' => 'https://api.frankfurter.dev/v2/rates',
        'names' => ['USD' => 'US dollar', 'ZWG' => 'Zimbabwe Gold', 'ZAR' => 'South African rand', 'ZMW' => 'Zambian kwacha', 'BWP' => 'Botswana pula', 'MZN' => 'Mozambican metical', 'MWK' => 'Malawian kwacha', 'NAD' => 'Namibian dollar', 'EUR' => 'Euro', 'GBP' => 'British pound',
            'CNY' => 'Chinese yuan', 'INR' => 'Indian rupee', 'AED' => 'UAE dirham', 'KES' => 'Kenyan shilling', 'TZS' => 'Tanzanian shilling', 'UGX' => 'Ugandan shilling', 'RWF' => 'Rwandan franc', 'ETB' => 'Ethiopian birr', 'NGN' => 'Nigerian naira', 'GHS' => 'Ghanaian cedi', 'LSL' => 'Lesotho loti', 'SZL' => 'Swazi lilangeni', 'AOA' => 'Angolan kwanza', 'CDF' => 'Congolese franc', 'MGA' => 'Malagasy ariary', 'AUD' => 'Australian dollar'],
        // Shown first, in this order. Where farm goods are bought and sold from here.
        'main' => ['USD', 'ZWG', 'ZAR', 'ZMW', 'BWP', 'MZN', 'EUR', 'GBP', 'CNY'],
    ],
];
