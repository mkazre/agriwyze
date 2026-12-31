<?php

/*
| Short lessons. parts: [title, text or list of texts]. quiz: [question, [answers], number of the right one from 0, why].
| Doses are never written here: they come only from config/medicines.php, through the treatment programme.
*/
return [
    'brooding' => ['name' => 'The first week of a chick', 'icon' => 'egg', 'about' => 'Heat, water, feed and space for day-old chicks.', 'parts' => [
        ['Before they arrive', ['Clean and dry the house, then lay dry litter as deep as your hand is wide. Close gaps where wind comes in at the height of a chick.', 'Put the heat on hours before the chicks come, so that the litter itself is warm. A chick loses heat through its feet.']],
        ['The chicks tell you if it is right', ['Spread out evenly, quietly eating and resting: the heat is right. Pressed together under the heat and crying: too cold. Far from the heat with open beaks: too hot. All on one side: wind comes in.', 'Look at them at night as well. Most losses from cold happen before sunrise.']],
        ['Water first, then feed', ['Give clean water at once, and dip the beaks of a few so that others follow. Put feed on paper or flat trays in the first days, so that every chick finds it.', 'After a day, feel the crops of about 30 chicks. Nearly all should be full and soft. An empty crop means the chick has not found feed or water, or is cold.']],
        ['Write it down', ['Count and write down the dead every day. A few in the first week are normal. A number that rises from day to day is not, and needs help today.']],
    ], 'quiz' => [
        ['The chicks press together under the heat and cry. What is wrong?', ['They are too cold', 'They are too hot', 'They are hungry'], 0, 'Chicks press together to share heat.'],
        ['When do you switch on the heat?', ['When the chicks are in the house', 'Hours before they arrive', 'Only at night'], 1, 'The litter must be warm when they step on it.'],
        ['What do you give first?', ['Feed', 'Medicine', 'Clean water'], 2, 'They have travelled and are thirsty. Water comes first.'],
        ['What does an empty crop after one day mean?', ['The chick has not eaten or drunk', 'The chick is healthy', 'The feed is too rich'], 0, 'A full, soft crop shows that a chick found feed and water.'],
        ['Deaths rise every day. What do you do?', ['Wait for a week', 'Get help today', 'Give more feed'], 1, 'A rising number shows a problem that will not stop alone.'],
    ]],
    'clean-farm' => ['name' => 'Keeping disease out', 'icon' => 'home', 'about' => 'Simple barriers that cost little and save whole flocks and herds.', 'parts' => [
        ['How disease comes in', ['It comes on boots, wheels, cages, borrowed tools, new animals, wild birds, rats and dirty water. You cannot see it.', 'So the cheapest protection is to let less in: fewer visitors, and none who saw other animals that day.']],
        ['One gate, one pair of boots', ['Keep boots and clothes that are only for your animal house. Wash off all mud before you step in a footbath: the liquid does not work through dirt. Change it when it is dirty.', 'Go to the youngest animals first and the sick ones last.']],
        ['New animals wait apart', ['Keep animals you buy away from yours for at least two weeks, with their own water and feed. Look at them every day. Many diseases show only after some days.']],
        ['When an animal dies', ['Do not eat it, sell it or feed it to dogs. Bury it deep or burn it. If several die suddenly, call the state veterinary office. Some diseases must be reported by law, and some make people ill.']],
    ], 'quiz' => [
        ['Why wash boots before the footbath?', ['To make them look good', 'The liquid does not work through mud', 'To save water'], 1, 'Dirt protects germs from the liquid.'],
        ['How long do new animals wait apart?', ['One night', 'Two days', 'At least two weeks'], 2, 'Many diseases take days before you see them.'],
        ['Which animals do you visit first?', ['The youngest', 'The sick', 'It does not matter'], 0, 'You carry germs from the sick to the weak if you go the other way.'],
        ['What do you do with an animal that died of an unknown cause?', ['Sell it quickly', 'Feed it to the dogs', 'Bury it deep or burn it'], 2, 'It can spread disease to animals and people.'],
        ['Several animals die suddenly. Who do you call?', ['The state veterinary office', 'The butcher', 'Nobody'], 0, 'Some diseases must be reported by law.'],
    ]],
    'waiting' => ['name' => 'Medicine and the waiting time', 'icon' => 'drop', 'about' => 'Why milk, eggs, meat and crops must wait after medicine or spray.', 'parts' => [
        ['What stays behind', ['After medicine, a little of it stays in meat, milk and eggs for some days. After a spray, a little stays on the crop. The waiting time on the label is how long until it is safe.', 'People who eat it too early can fall ill, and germs learn to live with the medicine, so that it stops working for animals and people.']],
        ['Read the label every time', ['The same illness can be treated with products that have very different waiting times. Meat, milk and eggs each have their own. If the label says a product is not for laying hens or milking cows, do not use it on them.']],
        ['Mark and write', ['Mark treated animals with paint or a tag. Write down the product, the day and the waiting time on the same day. '.env('FARM_BRAND', 'Agriwyze').' then counts the days and blocks the sale until it is safe.', 'Finish the whole treatment, also when the animal looks better after two days.']],
        ['What not to do', ['Do not use human medicine or old leftovers. Do not give more than the label says. Do not mix products unless the label or your vet says so.']],
    ], 'quiz' => [
        ['What is the waiting time?', ['Time until the medicine works', 'Time until meat, milk, eggs or crops are safe to eat', 'Time until you can buy more'], 1, 'It is how long traces stay behind.'],
        ['The animal looks well after two days of a five-day treatment. What now?', ['Stop and save the rest', 'Finish all five days', 'Give double and stop'], 1, 'Stopping early leaves the strongest germs alive.'],
        ['Are the waiting times for milk and meat the same?', ['Always', 'Often not: read both', 'Only in cattle'], 1, 'The label gives each one.'],
        ['A label says "not for laying hens". What does it mean for your layers?', ['Use half', 'Use it at night', 'Do not use it on them'], 2, 'Traces would go into the eggs.'],
        ['When do you write a treatment down?', ['On the same day', 'At the end of the month', 'Only if a buyer asks'], 0, 'Nobody remembers it exactly later.'],
    ]],
    'records' => ['name' => 'Five minutes of records a day', 'icon' => 'book', 'about' => 'Which numbers matter, and what they tell you.', 'parts' => [
        ['Why write', ['Without numbers you notice a problem when animals are dead or money is gone. With numbers you see it days before: hens drink less a day before they lay less.']],
        ['What to write', ['Every day: deaths, feed given, water, and eggs or milk. Every week: the weight of a few animals, always weighed in the same way. Every time: medicine, sprays, and money in and out.', 'Write it at the same hour, at the house or field. What you mean to write later is lost.']],
        ['Look back once a week', ['Compare this week with last week. Ask one question: what changed? Then change one thing, not five, so you know what helped.']],
        ['Feed is most of the cost', ['For most animals feed is the biggest cost. Kilograms of feed for each kilogram gained tells you if feed is wasted, stolen or poor. Lower is better.']],
    ], 'quiz' => [
        ['What often drops before hens lay less?', ['The water they drink', 'The price of eggs', 'The number of visitors'], 0, 'Water is one of the earliest signs.'],
        ['When is the best time to write?', ['At the end of the month', 'At the same hour each day, on the spot', 'When a problem comes'], 1, 'Numbers from memory are wrong.'],
        ['You want to improve. How many things do you change at once?', ['As many as possible', 'None', 'One'], 2, 'Otherwise you do not know what helped.'],
        ['What is usually the biggest cost of keeping animals?', ['Feed', 'Medicine', 'Light'], 0, 'So saving waste of feed pays most.'],
        ['Feed for each kilogram gained goes up. What does it mean?', ['Good news', 'Feed is wasted, stolen or poor, or animals are ill', 'Nothing'], 1, 'You use more feed for the same growth.'],
    ]],
    'price' => ['name' => 'What does it cost, and what must I get?', 'icon' => 'calc', 'about' => 'Break-even price, and why busy farms can still lose money.', 'parts' => [
        ['Count every cost', ['Chicks or seed, feed, medicine, heat, water, transport, packaging, and wages. Also count the feed eaten by animals that died, and your own time.', 'Costs you pay only once in years, such as a house, are shared over all the batches it serves.']],
        ['The break-even price', ['Add up all costs and divide by what you can really sell. Example: costs of 460 for 100 chicks, and 92 live to be sold. 460 divided by 92 is 5. At 5 you win nothing and lose nothing.', 'Below it, each sale costs you money, however many you sell.']],
        ['Know it before you start', ['Work it out with a price that is a little lower than today, and with some losses. If it still leaves something, start. If not, change the plan while it costs nothing.']],
        ['The day to sell', ['Animals that are ready keep eating. When one more day of feed costs more than the weight it adds is worth, each day loses money. Find the buyer before that day.']],
    ], 'quiz' => [
        ['Costs are 460 and 92 birds are sold. What is the break-even price?', ['4.60', '5.00', '9.20'], 1, '460 divided by 92 is 5.'],
        ['Why divide by birds sold, and not by chicks bought?', ['Dead birds bring no money', 'It is easier', 'Buyers ask for it'], 0, 'The birds you sell carry the cost of those that died.'],
        ['You sell below break-even, but sell very many. What happens?', ['You win more', 'You lose more', 'Nothing'], 1, 'Each sale adds to the loss.'],
        ['When should you work out the price?', ['After selling', 'Before you start', 'Never'], 1, 'Then a bad plan costs nothing.'],
        ['When is it time to sell a finished animal?', ['When a day of feed costs more than the weight it adds', 'When it stops eating', 'At the end of the year'], 0, 'After that day, each day loses money.'],
    ]],
    'soil' => ['name' => 'Soil: test, lime and feed', 'icon' => 'sprout', 'about' => 'Why fertiliser is wasted on sour soil, and how to take a sample.', 'parts' => [
        ['Sour soil locks food away', ['Many soils in high-rainfall and sandy areas are acid, or sour. Roots stay short, and plants cannot take up much of the fertiliser you paid for. Lime makes soil less sour.', 'Lime works slowly. Mix it in weeks to months before planting, not on planting day.']],
        ['How to take a sample', ['Walk in a zig-zag and take soil from 15 to 20 places, as deep as you plough. Mix it in a clean bucket, and send about half a kilogram to a laboratory. Stay away from old kraals, ash heaps and field edges.', 'Do it for each different field, not one for the whole farm.']],
        ['Give food at the right time', ['Basal fertiliser goes in at planting, near the seed but not touching it. Top dressing feeds the growing crop, when the soil is moist. Before heavy rain it washes away.']],
        ['Build the soil', ['Manure, compost and crop remains hold water and feed the life in the soil. Change crops from year to year, and let beans or groundnuts follow maize: they bring nitrogen.']],
    ], 'quiz' => [
        ['What does lime do?', ['Kills insects', 'Makes soil less sour', 'Replaces water'], 1, 'Less acid soil lets roots grow and take up food.'],
        ['When do you put on lime?', ['Well before planting', 'On harvest day', 'After the plants are tall'], 0, 'It needs time to work.'],
        ['From how many places do you take soil for one sample?', ['One', 'Two or three', '15 to 20'], 2, 'One place can be very different from the rest of the field.'],
        ['When is top dressing wasted?', ['On moist soil', 'Just before heavy rain', 'In the morning'], 1, 'The rain washes it away.'],
        ['What is good to plant after maize?', ['Beans or groundnuts', 'Maize again', 'Nothing ever'], 0, 'They bring nitrogen and break the cycle of pests.'],
    ]],
    'water' => ['name' => 'Water that lasts', 'icon' => 'rain', 'about' => 'Mulch, timing and drips: more harvest from each litre.', 'parts' => [
        ['Where water goes', ['On hot, bare soil much of the water dries off before a root drinks it. Weeds drink the rest. So cover the soil and weed early.']],
        ['When to water', ['Early morning is best. At noon much is lost. In the evening leaves stay wet all night, and fungus likes that. Water the soil, not the leaves.', 'Push a finger into the soil. Dry down to the second joint: water. Still moist: wait.']],
        ['Deep, not often', ['A little every day keeps roots at the top, where it dries first. Water well and less often, so roots go down. Young seedlings are the exception: they need it often.']],
        ['Catch the rain', ['Ridges across the slope, small basins and a tank under the roof keep water that would run off, together with your soil.']],
    ], 'quiz' => [
        ['What is the best time to water?', ['Noon', 'Early morning', 'Midnight'], 1, 'Less dries off, and leaves dry during the day.'],
        ['Why cover the soil with mulch?', ['It keeps water in and weeds down', 'It looks tidy', 'It keeps birds away'], 0, 'Bare soil loses water fast.'],
        ['A little water each day gives grown plants', ['deep roots', 'shallow roots', 'more fruit'], 1, 'Roots stay where the water is.'],
        ['Where do you put the water?', ['On the leaves', 'On the path', 'On the soil at the roots'], 2, 'Wet leaves invite fungus.'],
        ['How should ridges run on a slope?', ['Across it', 'Straight down', 'In circles'], 0, 'Across the slope they hold water and soil.'],
    ]],
    'pests' => ['name' => 'Look first, spray last', 'icon' => 'leaf', 'about' => 'Scouting for pests, and spraying safely when you must.', 'parts' => [
        ['Walk the field', ['Twice a week, look at 10 plants in each of 5 places. Look under leaves and inside the funnel of maize. Write down what you find. A few insects are no reason to spray, and many eat the pests.']],
        ['Other ways first', ['Clean seed, crops in turn, early planting, pulling out sick plants, traps, and picking by hand on small plots. They cost less, and pests cannot get used to them.']],
        ['If you spray', ['Choose a product that is registered for that pest on that crop. Read the label. Change to a product of another group next time: if you always use one group, the pests that survive are the ones it cannot kill.', 'Wear gloves, long clothes, boots and a mask. Keep the wind at your back. Do not spray in wind, before rain, or while bees fly.']],
        ['Afterwards', ['Wash yourself and your clothes, apart from those of the family. Never use the bottles again for water or food. Write down the product and the day, and wait as long as the label says before you pick.']],
    ], 'quiz' => [
        ['You find a few insects on two plants. What do you do?', ['Spray the whole field', 'Look again in a few days', 'Pull out the crop'], 1, 'A few do little harm, and some insects help you.'],
        ['Why change to another group of product?', ['It smells better', 'So pests do not get used to one', 'It is cheaper'], 1, 'The survivors of one group multiply.'],
        ['When do you not spray?', ['In wind or before rain', 'On a calm morning', 'When the leaves are dry'], 0, 'It drifts away or washes off.'],
        ['What do you do with an empty chemical bottle?', ['Use it for water', 'Never use it for food or water', 'Give it to children'], 1, 'Traces stay in it and can poison people.'],
        ['When may you pick after a spray?', ['The next morning', 'When it smells clean', 'After the days on the label'], 2, 'Until then it is not safe to eat.'],
    ]],
    'storage' => ['name' => 'Keep what you harvest', 'icon' => 'wheat', 'about' => 'Dry, clean and closed: grain without weevils and mould.', 'parts' => [
        ['Dry it well', ['Damp grain grows mould, and some moulds make a poison that you cannot see, taste or cook away. Dry on a sheet, not on bare ground. Bite a grain: it should crack, not bend.', 'A meter is better. For maize, 12.5% moisture or less is a common limit for storing.']],
        ['Clean the store', ['Sweep out old grain, burn it or feed it if it is sound, and close holes. Old grain brings weevils to the new. Keep bags on poles, away from the wall.']],
        ['Close it', ['Airtight bags or metal silos stop weevils without any chemical, because they run out of air. They work only if the grain is dry and the bag has no hole.']],
        ['Look every two weeks', ['Put your hand in: warm means trouble. Never eat, sell or feed mouldy grain. It harms animals too.']],
    ], 'quiz' => [
        ['How does dry maize behave when you bite it?', ['It bends', 'It cracks', 'It melts'], 1, 'Soft grain still holds too much water.'],
        ['Can you cook the mould poison away?', ['Yes', 'No'], 1, 'It stays after cooking.'],
        ['Why take out old grain first?', ['It brings weevils to the new', 'It is lighter', 'It is lucky'], 0, 'The insects move straight over.'],
        ['How do airtight bags work?', ['With poison', 'Insects run out of air', 'They keep it cold'], 1, 'So the bag must have no hole.'],
        ['The grain feels warm inside. What does it mean?', ['It is ready', 'It is spoiling', 'It is dry'], 1, 'Insects and mould make heat. Open and dry it.'],
    ]],
    'selling' => ['name' => 'Selling well', 'icon' => 'store', 'about' => 'Find the buyer first, show proof, and agree clearly.', 'parts' => [
        ['The buyer comes first', ['Look for a buyer before you plant or stock, and again some weeks before you are ready. When everyone sells in the same week, the price falls. Plan to be ready a little before or after.']],
        ['Good photos and honest words', ['Take photos in morning light, from close by, on a clean ground. Say the number, weight, age and when it can be collected. Say what is not perfect too. A buyer who is surprised does not come back.']],
        ['Proof is worth money', ['Records of vaccines, waiting times and weights show that your product is safe. Many buyers pay more for that, or choose you first.']],
        ['Agree before you load', ['Write down the price, the amount, the day, who pays transport, and how you are paid. Ask for a deposit on a large order. Count and weigh together. Check that the money has arrived in your account, not only that a message says so.']],
    ], 'quiz' => [
        ['When do you look for a buyer?', ['After harvest', 'Before you start, and again before you are ready', 'When it spoils'], 1, 'Then you can still change the plan.'],
        ['One crate has small fruit. What do you do?', ['Hide it at the bottom', 'Say so', 'Say nothing'], 1, 'Honest sellers get buyers back.'],
        ['A message says you were paid. What now?', ['Hand over at once', 'Check your balance first', 'Delete it'], 1, 'Messages can be false.'],
        ['What makes a buyer pay more?', ['Proof of vaccines and waiting times', 'A loud voice', 'A dark photo'], 0, 'It shows that the food is safe.'],
        ['What do you ask for with a large order?', ['A deposit', 'Nothing', 'A gift'], 0, 'It shows that the buyer is serious.'],
    ]],
    'borrow' => ['name' => 'Before you borrow', 'icon' => 'wallet', 'about' => 'When a loan helps a farm, and when it takes it away.', 'parts' => [
        ['A loan must earn more than it costs', ['Borrow for something that brings in more than the loan and its interest: pullets that lay, a pump that waters a field. Not for food, a wedding or an old debt.']],
        ['See the whole cost', ['Ask: how much do I pay back in all, and when? 5% a month sounds small, but over a year without paying back it adds 60% or more. Ask about fees and what you lose if you cannot pay.']],
        ['Pay when you earn', ['A crop pays once, at harvest. Eggs and milk pay each week. Choose a loan whose payments fall when your money comes in.']],
        ['Test a bad year', ['Work it out with a third less income. If you could still pay, the loan is safe enough. If not, borrow less, or save first with a group. Tell the lender early when it gets hard. Silence costs more.']],
    ], 'quiz' => [
        ['Which loan can pay for itself?', ['One for a feast', 'One for pullets that will lay', 'One to pay another loan'], 1, 'It brings in money to pay it back.'],
        ['Interest is 5% a month. What does a year add if you pay nothing back?', ['5%', '12%', '60% or more'], 2, 'Twelve times five is 60, and more if interest is added to interest.'],
        ['Your maize sells once a year. Which payments fit?', ['Every week', 'After harvest', 'Every day'], 1, 'Pay when the money comes in.'],
        ['How do you test if a loan is safe?', ['Count on a record year', 'Work with a third less income', 'Ask a friend'], 1, 'Bad seasons come.'],
        ['You see that you cannot pay next month. What do you do?', ['Tell the lender now', 'Change your phone number', 'Wait'], 0, 'Early, there are more ways to help you.'],
    ]],
    'first-aid' => ['name' => 'Is this animal sick?', 'icon' => 'paw', 'about' => 'A two-minute check every morning, and when to call a vet.', 'parts' => [
        ['Look from afar first', ['Before they notice you: is one alone, slow, with its head down, or not eating? Healthy animals come to feed. The one that stays behind is the one to look at.']],
        ['Then close', ['Eyes bright or dull. Nose clean or running. Breathing calm or heavy. Dung firm or loose, with blood or not. Coat smooth or rough. Walking on all legs or not. In birds, look at the droppings and the comb.']],
        ['First steps', ['Put the sick one apart, in shade, with clean water. Write down what you see and since when. Take photos for Doctor. Do not give medicine on a guess: it can hide the illness and harm the animal.']],
        ['Call a vet at once if', ['An animal cannot stand, breathes very hard, is swollen on the left side, bleeds, has a birth that does not move forward, or if several fall ill together. Blood from mouth or nose of a dead animal is a danger to people: do not touch or open it.']],
    ], 'quiz' => [
        ['Which animal do you look at first?', ['The one that stays behind', 'The biggest', 'The first at the feed'], 0, 'Sick animals leave the group and do not eat.'],
        ['What do you do first with a sick animal?', ['Sell it', 'Put it apart with shade and water', 'Give any medicine you have'], 1, 'It protects the others and calms the sick one.'],
        ['Why not give medicine on a guess?', ['It can hide the illness and do harm', 'It is always too weak', 'Animals do not need medicine'], 0, 'The wrong product wastes time and money, and can hurt.'],
        ['A dead cow has blood at the nose. What do you do?', ['Open it to look', 'Do not touch it, and call the vet', 'Eat it quickly'], 1, 'It can be anthrax, which kills people.'],
        ['Several animals fall ill on the same day. What now?', ['Call a vet at once', 'Wait three days', 'Move them to a neighbour'], 0, 'It may spread fast, and may have to be reported.'],
    ]],
];
