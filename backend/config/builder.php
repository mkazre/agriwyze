<?php

/*
| Farm builder: example prices in USD (the farmer types in their own), and the space,
| feeder and water rules used to size each building.
| key => [name, unit, price]
*/

return [
    'prices' => [
        'cement' => ['Cement', '50 kg bag', 12], 'river_sand' => ['River sand', 'm³', 18], 'pit_sand' => ['Pit sand', 'm³', 15], 'stone' => ['Crushed stone, 19 mm', 'm³', 32],
        'brick' => ['Common bricks', '1,000', 95], 'mesh_ref' => ['Steel mesh for the floor (Ref 100)', 'm²', 2.2], 'dpc' => ['Damp proof sheet', 'm²', 0.6],
        'pole' => ['Treated poles, 3.6 m by 100 to 125 mm', 'each', 9], 'pole_steel' => ['Steel posts, 76 mm, 3 m', 'each', 22], 'timber' => ['Roof timber, 114 by 38 mm', 'm', 2.1], 'purlin' => ['Purlins, 76 by 50 mm', 'm', 1.5],
        'sheet' => ['Roof sheets, 0.4 mm', 'm²', 7.5], 'ridge' => ['Ridge cap', 'm', 4.5], 'nails' => ['Roof screws and nails', 'kg', 3], 'chicken_wire' => ['Chicken wire, 13 mm', 'm²', 1.6], 'curtain' => ['Side curtain, woven plastic', 'm²', 1.4],
        'door' => ['Door with frame and lock', 'each', 65], 'gate' => ['Steel gate, 1.2 m', 'each', 45], 'gate_big' => ['Farm gate, 3.6 m', 'each', 110], 'paint' => ['Lime wash and paint', 'litre', 2],
        'slat' => ['Hardwood slats, 75 by 25 mm', 'm', 0.9], 'board' => ['Wall boards or offcuts', 'm²', 5], 'pipe_rail' => ['Pipe rails, 48 mm', 'm', 4.2], 'trough' => ['Feed trough', 'm', 9], 'hayrack' => ['Hay rack', 'm', 11], 'concrete_trough' => ['Water trough, 200 litres', 'each', 60],
        'feeder' => ['Tube feeder, 12 kg', 'each', 7], 'chick_feeder' => ['Chick feeder tray', 'each', 2], 'drinker' => ['Bell drinker', 'each', 14], 'chick_drinker' => ['Chick drinker, 4 litres', 'each', 3], 'brooder' => ['Gas brooder for 500 chicks', 'each', 60], 'nest' => ['Nest boxes, for each hole', 'hole', 6], 'perch' => ['Perches', 'm', 1.2], 'litter' => ['Wood shavings', 'bag', 2], 'bulb' => ['LED lights with cable', 'each', 9], 'footbath' => ['Footbath', 'each', 10],
        'nipple' => ['Nipple drinker', 'each', 4], 'farrow' => ['Rails to protect piglets', 'pen', 45], 'heat' => ['Heat lamp for piglets', 'each', 14], 'cage' => ['Rabbit cage of welded wire', 'each', 24], 'nestbox' => ['Nest box for rabbits', 'each', 6], 'cage_feeder' => ['Cage feeder and bottle', 'set', 7],
        'dig' => ['Digging and shaping soil', 'm³', 3.5], 'liner' => ['Dam liner, 500 micron', 'm²', 3.8], 'pvc110' => ['PVC pipe, 110 mm', 'm', 5.5], 'pvc50' => ['PVC pipe, 50 mm', 'm', 2.4], 'screen' => ['Inlet and outlet screens', 'set', 18], 'net_bird' => ['Bird net', 'm²', 0.6], 'aerator' => ['Paddle or air pump', 'each', 280], 'harvest_net' => ['Harvest net, 15 m', 'each', 90],
        'hive' => ['Hive (Kenya top bar or Langstroth)', 'each', 55], 'stand' => ['Hive stand with grease cups', 'each', 12], 'bee_suit' => ['Bee suit, gloves and smoker', 'set', 70],
        'drip' => ['Drip line, 16 mm', 'm', 0.16], 'mainline' => ['Main pipe, 50 to 63 mm', 'm', 3.2], 'fittings' => ['Valves, filter and fittings', 'set', 180], 'sprinkler' => ['Sprinklers on stands with pipe', 'each', 28], 'tank' => ['Water tank, 5,000 litres', 'each', 420], 'tankstand' => ['Tank stand', 'each', 260], 'pump' => ['Solar pump, 1 to 2 kW, with panels', 'each', 1100],
        'fence_mesh' => ['Fence mesh, 1.2 m high', 'm', 2.3], 'fence_wire' => ['Barbed wire, for each strand', 'm', 0.12], 'fence_pole' => ['Fence poles', 'each', 4],
        'tunnel' => ['Tunnel frame with plastic, 8 m wide', 'm²', 11], 'shadenet' => ['Shade net, 40%', 'm²', 0.9], 'trellis' => ['Stakes and string', 'm of row', 0.35], 'trellis_wire' => ['Posts and wires for fruit rows', 'm of row', 1.6], 'tree' => ['Young trees', 'each', 5], 'plantlet' => ['Young plants', 'each', 0.12], 'seedling' => ['Seedlings', '1,000', 28], 'seed' => ['Seed', 'kg', 4], 'seed_potato' => ['Seed potatoes', '30 kg bag', 32], 'compost' => ['Compost or old manure', 't', 20], 'mulch' => ['Mulch', 't', 12], 'windbreak' => ['Windbreak trees', 'each', 1],
        'labour' => ['Builders and helpers', 'day', 15],
    ],

    // birds on one square metre, birds for each feeder and drinker
    'birds' => ['broilers' => [10, 50, 80], 'layers' => [5, 40, 80], 'roadrunners' => [6, 50, 80], 'turkeys' => [2.5, 30, 50]],

    // kilograms of seed for a hectare, or plants raised as seedlings
    'seed' => ['maize' => 25, 'soybeans' => 80, 'wheat' => 110, 'groundnuts' => 90, 'sugar_beans' => 80, 'sorghum' => 8, 'cotton' => 20, 'butternut' => 3, 'peas' => 100, 'potatoes' => 2000],
    'by_seedling' => ['tobacco', 'tomatoes', 'onions', 'cabbage', 'leafy_greens', 'peppers'],
];
