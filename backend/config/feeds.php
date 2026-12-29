<?php

/*
| Typical as-fed composition for planning: ME (poultry) in kcal/kg, everything
| else in %. Real batches vary, so use a laboratory result when you have one.
| max = usual safe inclusion ceiling in % of the mix.
*/
return [
    'ingredients' => [
        ['name' => 'Maize', 'price' => 0.30, 'max' => 70, 'nutrients' => ['ME' => 3350, 'CP' => 8.5, 'Ca' => 0.02, 'P' => 0.28, 'Lys' => 0.26, 'Met' => 0.18, 'Fibre' => 2.2]],
        ['name' => 'Sorghum', 'price' => 0.26, 'max' => 40, 'nutrients' => ['ME' => 3250, 'CP' => 9.5, 'Ca' => 0.03, 'P' => 0.30, 'Lys' => 0.22, 'Met' => 0.16, 'Fibre' => 2.5]],
        ['name' => 'Wheat bran', 'price' => 0.20, 'max' => 15, 'nutrients' => ['ME' => 1300, 'CP' => 15.5, 'Ca' => 0.13, 'P' => 1.10, 'Lys' => 0.60, 'Met' => 0.22, 'Fibre' => 10.5]],
        ['name' => 'Soya bean meal', 'price' => 0.62, 'max' => 40, 'nutrients' => ['ME' => 2250, 'CP' => 44, 'Ca' => 0.30, 'P' => 0.65, 'Lys' => 2.70, 'Met' => 0.62, 'Fibre' => 7.0]],
        ['name' => 'Full-fat soya (roasted)', 'price' => 0.68, 'max' => 20, 'nutrients' => ['ME' => 3300, 'CP' => 37, 'Ca' => 0.25, 'P' => 0.58, 'Lys' => 2.25, 'Met' => 0.52, 'Fibre' => 5.5]],
        ['name' => 'Sunflower cake', 'price' => 0.34, 'max' => 12, 'nutrients' => ['ME' => 1600, 'CP' => 30, 'Ca' => 0.35, 'P' => 0.95, 'Lys' => 1.00, 'Met' => 0.65, 'Fibre' => 22]],
        ['name' => 'Cottonseed cake', 'price' => 0.36, 'max' => 5, 'nutrients' => ['ME' => 1850, 'CP' => 38, 'Ca' => 0.18, 'P' => 1.10, 'Lys' => 1.55, 'Met' => 0.55, 'Fibre' => 13]],
        ['name' => 'Fish meal', 'price' => 1.40, 'max' => 6, 'nutrients' => ['ME' => 2800, 'CP' => 60, 'Ca' => 5.0, 'P' => 3.0, 'Lys' => 4.50, 'Met' => 1.65, 'Fibre' => 0.7]],
        ['name' => 'Vegetable oil', 'price' => 1.50, 'max' => 5, 'nutrients' => ['ME' => 8800]],
        ['name' => 'Limestone flour', 'price' => 0.10, 'max' => 10, 'nutrients' => ['Ca' => 38]],
        ['name' => 'Mono-calcium phosphate', 'price' => 0.95, 'max' => 3, 'nutrients' => ['Ca' => 16, 'P' => 21]],
        ['name' => 'Lysine HCl', 'price' => 2.60, 'max' => 0.5, 'nutrients' => ['CP' => 94, 'Lys' => 78]],
        ['name' => 'DL-Methionine', 'price' => 4.20, 'max' => 0.4, 'nutrients' => ['CP' => 58, 'Met' => 98]],
        ['name' => 'Salt', 'price' => 0.20, 'min' => 0.3, 'max' => 0.4, 'nutrients' => []],
        ['name' => 'Vitamin and mineral premix', 'price' => 3.50, 'min' => 0.25, 'max' => 0.5, 'nutrients' => []],
    ],
    'targets' => [
        'broiler_starter' => ['name' => 'Broiler starter', 'needs' => ['ME' => ['min' => 2950], 'CP' => ['min' => 21.5, 'max' => 24], 'Ca' => ['min' => 0.95, 'max' => 1.1], 'P' => ['min' => 0.65], 'Lys' => ['min' => 1.25], 'Met' => ['min' => 0.5], 'Fibre' => ['max' => 5]]],
        'broiler_finisher' => ['name' => 'Broiler finisher', 'needs' => ['ME' => ['min' => 3100], 'CP' => ['min' => 18, 'max' => 21], 'Ca' => ['min' => 0.8, 'max' => 0.95], 'P' => ['min' => 0.55], 'Lys' => ['min' => 1.0], 'Met' => ['min' => 0.42], 'Fibre' => ['max' => 5]]],
        'layer' => ['name' => 'Layer mash', 'needs' => ['ME' => ['min' => 2700], 'CP' => ['min' => 16.5, 'max' => 19], 'Ca' => ['min' => 3.6, 'max' => 4.2], 'P' => ['min' => 0.55], 'Lys' => ['min' => 0.8], 'Met' => ['min' => 0.38], 'Fibre' => ['max' => 7]]],
        'free_range' => ['name' => 'Free-range grower', 'needs' => ['ME' => ['min' => 2650], 'CP' => ['min' => 15, 'max' => 18], 'Ca' => ['min' => 0.8, 'max' => 1.2], 'P' => ['min' => 0.5], 'Lys' => ['min' => 0.7], 'Met' => ['min' => 0.3], 'Fibre' => ['max' => 8]]],
    ],
];
