<?php

/*
| Weather: where it comes from, and what it means for each animal and crop.
| Without a contact address nothing is fetched: the forecast service asks every user for one.
| Only a point on the map, rounded to about 5 km, is ever sent out.
*/
return [
    'on' => (bool) env('WEATHER_ON', true),
    'contact' => env('WEATHER_CONTACT'),
    'forecast' => 'https://api.met.no/weatherapi/locationforecast/2.0/complete',
    'history' => 'https://power.larc.nasa.gov/api/temporal/daily/point',
    'years' => 20,

    // Good spraying: wind in km/h, warmth, and "delta T" (how fast drops dry). Then dry hours after it.
    'spray' => ['wind' => [3, 15], 'max_temp' => 30, 'delta' => [2, 8], 'dry_hours' => 4],

    // Heat: "thi" joins warmth and damp in one number, "temp" is the air alone. [measure, watch, act now]
    'heat' => [
        'broilers' => ['temp', 30, 34], 'layers' => ['temp', 31, 35], 'turkeys' => ['temp', 31, 35], 'roadrunners' => ['temp', 34, 38],
        'dairy' => ['thi', 78, 84], 'beef' => ['thi', 80, 86], 'goats' => ['thi', 82, 88], 'sheep' => ['thi', 80, 86], 'pigs' => ['thi', 79, 84], 'rabbits' => ['temp', 30, 34],
    ],
    // Young birds need extra warmth until this age in days.
    'cold' => ['broilers' => [21], 'layers' => [28], 'turkeys' => [35], 'roadrunners' => [28]],

    /*
    | Crop water use: factor at the start, in full leaf and at the end; root depth in metres; the share of
    | soil water it takes easily; how strongly yield falls when it is thirsty (null = we do not predict yield);
    | and the night in °C that harms it. Cool-season crops are grown with watering here, so rain alone says nothing of them.
    */
    'crops' => [
        'maize' => [0.3, 1.2, 0.5, 1.0, 0.55, 1.25, 2], 'soybeans' => [0.4, 1.15, 0.5, 0.9, 0.5, 0.85, 2], 'wheat' => [0.5, 1.15, 0.3, 1.0, 0.55, null, -2],
        'groundnuts' => [0.4, 1.15, 0.6, 0.7, 0.5, 0.7, 2], 'sugar_beans' => [0.4, 1.15, 0.35, 0.6, 0.45, 1.15, 2], 'sorghum' => [0.3, 1.05, 0.55, 1.2, 0.55, 0.9, 2],
        'tobacco' => [0.5, 1.1, 0.8, 0.8, 0.55, 0.9, 2], 'cotton' => [0.35, 1.15, 0.6, 1.2, 0.65, 0.85, 3],
        'tomatoes' => [0.6, 1.15, 0.8, 0.9, 0.4, 1.05, 3], 'onions' => [0.7, 1.05, 0.75, 0.4, 0.3, null, -2], 'cabbage' => [0.7, 1.05, 0.95, 0.5, 0.45, 0.95, -3],
        'leafy_greens' => [0.7, 1.0, 0.95, 0.4, 0.3, null, -2], 'potatoes' => [0.5, 1.15, 0.75, 0.5, 0.35, 1.1, 1], 'peppers' => [0.6, 1.05, 0.9, 0.7, 0.3, 1.1, 3],
        'butternut' => [0.5, 1.0, 0.8, 0.9, 0.5, null, 3], 'peas' => [0.5, 1.15, 1.1, 0.7, 0.35, null, -1],
        'apples' => [0.95, 0.95, 0.95, 1.2, 0.5, null, -2], 'avocado' => [0.85, 0.85, 0.85, 0.8, 0.7, null, 0], 'citrus' => [0.65, 0.65, 0.65, 1.2, 0.5, null, -2], 'mango' => [0.85, 0.85, 0.85, 1.4, 0.5, null, 1],
        'banana' => [1.1, 1.1, 1.1, 0.7, 0.35, null, 4], 'blueberry' => [0.9, 0.9, 0.9, 0.5, 0.5, null, -2], 'macadamia' => [0.8, 0.8, 0.8, 1.0, 0.5, null, 0], 'strawberry' => [0.85, 0.85, 0.85, 0.25, 0.2, null, -1],
    ],
    /*
    | For planting with watering: the average day (night and day together, °C) it can bear, likes from, likes up to
    | and bears no more; and how much of the harvest leaf disease can take when it rains every day.
    */
    'warmth' => [
        'maize' => [10, 18, 30, 40, 0.1], 'soybeans' => [10, 20, 30, 38, 0.1], 'wheat' => [5, 13, 21, 27, 0.8], 'groundnuts' => [14, 21, 31, 40, 0.2], 'sugar_beans' => [9, 16, 24, 32, 0.4],
        'sorghum' => [12, 21, 33, 40, 0.1], 'tobacco' => [13, 20, 29, 36, 0.2], 'cotton' => [15, 22, 33, 40, 0.2], 'tomatoes' => [10, 18, 26, 34, 0.7], 'onions' => [6, 12, 21, 29, 0.7], 'cabbage' => [6, 13, 21, 30, 0.4],
        'leafy_greens' => [6, 13, 22, 31, 0.3], 'potatoes' => [8, 14, 22, 29, 0.6], 'peppers' => [11, 19, 27, 35, 0.5], 'butternut' => [11, 19, 28, 36, 0.4], 'peas' => [5, 11, 19, 27, 0.6],
    ],
    // Crops with an official planting season: country => crop => months. Outside it we never suggest a date.
    'season' => ['ZW' => ['tobacco' => [9, 10, 11, 12], 'cotton' => [10, 11, 12]]],
    'soil' => 120, // mm of water that one metre of ordinary loam can give to plants
];
