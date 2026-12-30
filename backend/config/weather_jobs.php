<?php

/*
| What to do about the weather. Danger => kind of enterprise => [job, why it matters, [steps]].
| :name is what they farm, :fact is the number behind it. Never put a medicine or a dose here.
*/
$shade = 'Give shade, and leave them in peace between 10 in the morning and 4 in the afternoon.';

return [
    'cold' => [
        'chicks' => ['Keep the :name warm tonight', ':fact Chicks cannot warm themselves. They crowd together, smother each other and stop eating.', ['Light the heat source before sunset and check that it lasts until morning.', 'Close the curtains on the windy side. Leave a gap at the top for fresh air.', 'Top up dry litter, a hand deep.', 'Look at them two hours after dark. If they crowd under the heat, add heat. If they stay away from it, use less.', 'Have a backup ready: charcoal, gas or bulbs. Never let smoke stay in the house.']],
        'birds' => ['Close the house for a cold night: :name', ':fact Cold birds eat more, lay less and catch chest diseases.', ['Close the curtains on the windy side before sunset. Leave a gap at the top so that damp air can leave.', 'Add dry litter, and take out any wet patches.', 'Give the main feed in the late afternoon. Digesting it keeps them warm.', 'Open up again when the sun is on the house.']],
        'cattle' => ['Shelter the :name from the cold night', ':fact Thin animals and calves suffer first.', ['Move calves and thin animals behind a wall, a hedge or a windbreak.', 'Give hay in the evening. Rough feed keeps them warm.', 'Dry the udder well after milking.']],
        'small' => ['Bring the :name in before the cold night', ':fact Kids and lambs can die of cold in one night, above all when they are wet.', ['Close them in a dry, raised or bedded shed before sunset.', 'Put the youngest with their mothers in the warmest corner, with dry grass.', 'Check that new-born ones have drunk.', 'Let them out when the dew has dried.']],
        'pigs' => ['Give the :name a warm, dry bed tonight', ':fact Piglets chill quickly and are then crushed or get diarrhoea.', ['Put a deep layer of dry straw or grass in the sleeping corner.', 'Turn on the heat for piglets, or close off a small creep with sacks on top.', 'Close openings at the height of the pigs. Leave air moving above them.']],
        'rabbits' => ['Protect the :name from the cold night', ':fact Young ones in the nest are at most risk.', ['Hang sacks on the windy side of the hutches.', 'Fill the nest boxes with dry grass.', 'Check the nests in the morning, and put back any young that fell out.']],
        'fish' => ['Feed the :name less while it is cold', ':fact Tilapia eat little below 20 °C, and feed that is left spoils the water.', ['Halve the feed. Stop if they do not finish it in 15 minutes.', 'Feed once a day, in the warm afternoon.', 'Do not net, move or grade them now.']],
    ],
    'heat' => [
        'chicks' => ['Heat: turn down the warmth for the :name', ':fact Chicks that pant and stay away from the heat source are too hot.', ['Turn the heat down or off by day.', 'Open the curtains on the side away from the wind.', 'Give cool, fresh water three times a day.']],
        'birds' => ['Heat: keep the :name cool', ':fact Hot birds stop eating, lay less and can die within hours.', ['Fill drinkers with cool water early, and again at noon. Add drinkers if you can.', 'Take the feed away from 11 until 4. Feed early and in the evening.', 'Open all sides. Wet the roof and the ground outside, not the litter.', 'Do not catch, vaccinate or move them in the heat.', 'Walk through every two hours. Open beaks and wings held out mean act now.']],
        'cattle' => ['Heat: keep the :name cool', ':fact Heat takes away milk, weight and fertility.', [$shade, 'Give clean water all day: a cow in milk can drink 100 litres in this heat.', 'Graze early and late. Give the main feed in the evening.', 'Milk, dip and move them before 9 in the morning.']],
        'small' => ['Heat: keep the :name cool', ':fact They stop grazing, and kids and lambs dry out.', [$shade, 'Give fresh water twice a day.', 'Do not dip, dose, drive or load them in the heat.']],
        'pigs' => ['Heat: keep the :name cool', ':fact Pigs cannot sweat. Fat pigs and sows near farrowing can die.', ['Wet the floor or make a wallow, and wet their backs with drops, not with a flood of cold water.', 'Check that every drinker runs.', 'Feed early in the morning and in the evening.', 'Do not load or mix pigs today.']],
        'rabbits' => ['Heat: keep the :name cool', ':fact Rabbits suffer from heat more than any other animal here.', ['Move hutches into full shade, and hang wet sacks on the sunny side.', 'Put a frozen bottle of water in each cage.', 'Do not mate them now. Males are not fertile in the heat.']],
        'fish' => ['Heat: look at the pond at dawn', ':fact Warm water holds less air for the fish.', ['Look at the pond at sunrise. Fish that gasp at the surface need air now.', 'Let fresh water fall into the pond, from a height.', 'Feed less, and not after 4 in the afternoon.', 'Do not add manure.']],
        'bees' => ['Heat: give the bees water and shade', ':fact Combs soften in this heat, and a thirsty colony leaves.', ['Fill a shallow dish with stones and water near the hives.', 'Shade the hives in the afternoon.', 'Do not open the hives now.']],
        'crops' => ['Heat: protect the :name', ':fact Flowers drop and fruit burns above 35 °C.', ['Water early in the morning, so that the soil is wet before the heat.', 'Mulch between the plants.', 'Do not spray or put on fertiliser in the heat.', 'Leave the leaves on. They shade the fruit.']],
    ],
    'wet' => [
        'chicks' => ['Keep the litter dry: :name', ':fact Wet litter brings coccidiosis and bad air.', ['Clear the drains and close the side where the rain blows in.', 'Take out wet litter and put in dry.', 'Lift the drinkers to back height so that they do not spill.', 'Look at the droppings each morning for blood.']],
        'birds' => ['Keep the litter dry: :name', ':fact Wet litter brings coccidiosis, bad air and dirty eggs.', ['Clear the drains and close the side where the rain blows in.', 'Take out wet litter and put in dry.', 'Look at the droppings each morning for blood.', 'Keep feed off the floor. Damp feed grows poisonous mould.']],
        'cattle' => ['Get the :name ready for wet days', ':fact Mud brings mastitis and foot rot, and ticks hatch after rain.', ['Scrape the mud at the gate and at the trough.', 'Give a dry place to lie down.', 'Wash and dry the teats before milking.', 'Do not miss the next dip. Move it to a dry morning, because rain washes it off.']],
        'small' => ['Keep the :name off wet grass', ':fact Worms climb wet grass, and wet feet rot.', ['Let them out when the grass is dry, not at dawn.', 'Graze higher, drier ground.', 'Clean and bed the shed.', 'Look inside the lower eyelids this week. Pale means worms.']],
        'pigs' => ['Rain: keep the :name dry', ':fact Wet, cold floors bring coughs and diarrhoea.', ['Clear the drains round the pens.', 'Give dry bedding in the sleeping corner.', 'Keep feed bags off the floor and under a roof.']],
        'rabbits' => ['Rain: keep the :name dry', ':fact Wet hutches and wet greens kill rabbits.', ['Check the roof of each hutch.', 'Let greens dry in the shade before you feed them.', 'Clean out damp bedding.']],
        'fish' => ['Get the pond ready for heavy rain', ':fact The pond can overflow and the fish swim away. Muddy water takes their air.', ['Check the overflow pipe and its screen.', 'Fix low places in the wall.', 'Lead dirty water from the hill around the pond.', 'Look at the fish at dawn after the storm, and do not feed until they are calm.']],
        'bees' => ['Get the hives ready for wet days', ':fact Bees cannot fly in the rain and live on what they stored.', ['Check that the lids are tight and that hives lean a little forward.', 'Cut grass under the hives.', 'Do not take honey before the rain.']],
        'crops' => ['Get the :name ready for heavy rain', ':fact Heavy rain washes away soil, fertiliser and spray.', ['Clear the drains and open the ends of the furrows.', 'Do not put on fertiliser or spray until it has passed.', 'Pick what is ripe before it comes.', 'Tie up tall plants.', 'When it has dried, look for leaf spots, and see if your protective spray must be repeated.']],
    ],
    'frost' => [
        'crops' => ['Cover the :name before the frost', ':fact One night can kill it.', ['Water the soil in the afternoon. Wet soil holds warmth.', 'Cover plants before sunset with grass, sacks or sheets on sticks. The cover must not touch the leaves.', 'Take covers off when the sun is up.', 'Pick what is ready today.', 'Do not cut off burnt leaves for a week. New shoots may come.']],
    ],
    'disease' => [
        'crops' => ['Check the :name for leaf disease', ':fact Fungus grows fast on wet leaves, and is hard to stop once you see it.', ['Look under the leaves of 20 plants in five places, early in the morning.', 'Look for brown or grey spots, and white growth underneath.', 'Take off sick leaves and burn or bury them.', 'If your last protective spray is more than a week old or the rain washed it off, spray again at the next dry time.', 'If you are not sure what it is, scan a leaf with the Doctor.']],
    ],
    'thirst' => [
        'crops' => ['Water the :name this week', ':fact', ['Water early in the morning or in the evening.', 'Split it into two or three times. Sandy soil needs it more often.', 'Dig with your finger: the soil must be damp a hand deep.', 'If you cannot water, mulch between the rows and take out weeds. They drink first.']],
    ],
];
