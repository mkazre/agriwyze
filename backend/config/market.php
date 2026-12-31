<?php

/*
| What can be sold in the market. "wait" says which waiting time after medicine counts: the one for meat,
| or the one for milk and eggs. "from" are the farm types that produce it; "books" is the sales account.
*/
$bird = ['bird', 'kg'];
$head = ['animal', 'kg'];
$crop = ['kg', 'bag', 'crate', 'box', 'tonne', 'bundle', 'head'];

return [
    'groups' => ['animals' => 'Live animals', 'food' => 'Animal products', 'crops' => 'Crops and fruit', 'inputs' => 'Young stock and inputs'],
    'items' => [
        'chickens' => ['name' => 'Chickens', 'group' => 'animals', 'icon' => 'hen', 'units' => $bird, 'wait' => 'meat', 'from' => ['broilers', 'layers', 'roadrunners'], 'books' => '4010'],
        'turkeys' => ['name' => 'Turkeys, ducks and geese', 'group' => 'animals', 'icon' => 'hen', 'units' => $bird, 'wait' => 'meat', 'from' => ['turkeys'], 'books' => '4010'],
        'cattle' => ['name' => 'Cattle', 'group' => 'animals', 'icon' => 'cow', 'units' => $head, 'wait' => 'meat', 'from' => ['beef', 'dairy'], 'books' => '4010', 'permit' => true],
        'goats' => ['name' => 'Goats', 'group' => 'animals', 'icon' => 'goat', 'units' => $head, 'wait' => 'meat', 'from' => ['goats'], 'books' => '4010', 'permit' => true],
        'sheep' => ['name' => 'Sheep', 'group' => 'animals', 'icon' => 'sheep', 'units' => $head, 'wait' => 'meat', 'from' => ['sheep'], 'books' => '4010', 'permit' => true],
        'pigs' => ['name' => 'Pigs', 'group' => 'animals', 'icon' => 'pig', 'units' => $head, 'wait' => 'meat', 'from' => ['pigs'], 'books' => '4010', 'permit' => true],
        'rabbits' => ['name' => 'Rabbits', 'group' => 'animals', 'icon' => 'rabbit', 'units' => $head, 'wait' => 'meat', 'from' => ['rabbits'], 'books' => '4010'],
        'eggs' => ['name' => 'Eggs', 'group' => 'food', 'icon' => 'egg', 'units' => ['tray', 'dozen', 'egg', 'box'], 'wait' => 'milk', 'from' => ['layers', 'roadrunners'], 'books' => '4030', 'food' => true],
        'milk' => ['name' => 'Milk and dairy', 'group' => 'food', 'icon' => 'cow', 'units' => ['litre', 'kg'], 'wait' => 'milk', 'from' => ['dairy', 'goats'], 'books' => '4020', 'food' => true],
        'meat' => ['name' => 'Meat', 'group' => 'food', 'icon' => 'cow', 'units' => ['kg', 'carcass'], 'wait' => 'meat', 'from' => ['beef', 'goats', 'sheep', 'pigs', 'broilers', 'rabbits', 'turkeys'], 'books' => '4010', 'food' => true],
        'fish' => ['name' => 'Fish', 'group' => 'food', 'icon' => 'fish', 'units' => ['kg', 'fish'], 'wait' => 'meat', 'from' => ['fish'], 'books' => '4010', 'food' => true],
        'honey' => ['name' => 'Honey and wax', 'group' => 'food', 'icon' => 'hive', 'units' => ['kg', 'jar', 'bucket'], 'wait' => 'meat', 'from' => ['bees'], 'books' => '4000', 'food' => true],
        'grain' => ['name' => 'Maize and grain', 'group' => 'crops', 'icon' => 'maize', 'units' => ['tonne', 'bag', 'kg', 'bucket'], 'wait' => 'meat', 'from' => ['maize', 'wheat', 'sorghum'], 'books' => '4000', 'food' => true],
        'beans' => ['name' => 'Beans, nuts and oil seeds', 'group' => 'crops', 'icon' => 'pea', 'units' => ['bag', 'kg', 'tonne', 'bucket'], 'wait' => 'meat', 'from' => ['soybeans', 'groundnuts', 'sugar_beans', 'peas', 'macadamia'], 'books' => '4000', 'food' => true],
        'tomatoes' => ['name' => 'Tomatoes', 'group' => 'crops', 'icon' => 'tomato', 'units' => ['crate', 'box', 'kg'], 'wait' => 'meat', 'from' => ['tomatoes'], 'books' => '4000', 'food' => true],
        'onions' => ['name' => 'Onions', 'group' => 'crops', 'icon' => 'onion', 'units' => ['pocket', 'kg', 'bag'], 'wait' => 'meat', 'from' => ['onions'], 'books' => '4000', 'food' => true],
        'potatoes' => ['name' => 'Potatoes and roots', 'group' => 'crops', 'icon' => 'potato', 'units' => ['pocket', 'bag', 'kg'], 'wait' => 'meat', 'from' => ['potatoes'], 'books' => '4000', 'food' => true],
        'greens' => ['name' => 'Cabbage and leafy greens', 'group' => 'crops', 'icon' => 'cabbage', 'units' => ['head', 'bundle', 'kg', 'crate'], 'wait' => 'meat', 'from' => ['cabbage', 'leafy_greens'], 'books' => '4000', 'food' => true],
        'vegetables' => ['name' => 'Other vegetables', 'group' => 'crops', 'icon' => 'pepper', 'units' => $crop, 'wait' => 'meat', 'from' => ['peppers', 'butternut', 'peas'], 'books' => '4000', 'food' => true],
        'fruit' => ['name' => 'Fruit', 'group' => 'crops', 'icon' => 'mango', 'units' => $crop, 'wait' => 'meat', 'from' => ['apples', 'avocado', 'citrus', 'mango', 'banana', 'blueberry', 'strawberry'], 'books' => '4000', 'food' => true],
        'other-crops' => ['name' => 'Cotton, tobacco and other crops', 'group' => 'crops', 'icon' => 'cotton', 'units' => ['kg', 'bale', 'tonne'], 'wait' => null, 'from' => ['cotton', 'tobacco'], 'books' => '4000'],
        'chicks' => ['name' => 'Chicks and young birds', 'group' => 'inputs', 'icon' => 'hen', 'units' => ['bird', 'box'], 'wait' => null, 'from' => ['broilers', 'layers', 'roadrunners', 'turkeys'], 'books' => '4010'],
        'seedlings' => ['name' => 'Seedlings and planting stock', 'group' => 'inputs', 'icon' => 'sprout', 'units' => ['plant', 'tray', 'bundle'], 'wait' => null, 'from' => [], 'books' => '4000'],
        'hay' => ['name' => 'Hay, silage and feed', 'group' => 'inputs', 'icon' => 'wheat', 'units' => ['bale', 'kg', 'tonne', 'bag'], 'wait' => null, 'from' => [], 'books' => '4000'],
        'manure' => ['name' => 'Manure and compost', 'group' => 'inputs', 'icon' => 'sprout', 'units' => ['bag', 'tonne', 'load'], 'wait' => null, 'from' => [], 'books' => '4090'],
    ],
    'buyers' => ['home' => 'My own home', 'shop' => 'Shop or market stall', 'restaurant' => 'Restaurant, hotel or school', 'trader' => 'Trader or transporter', 'processor' => 'Butchery, mill or processor', 'export' => 'Exporter', 'farm' => 'Another farm'],
];
