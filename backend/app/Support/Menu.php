<?php

namespace App\Support;

/**
 * The menu of the farm panel, and the source of the guided tour and of the tools that
 * appear as a farmer grows. Link: [url, name, role area, icon, feature, level, about].
 * Level 1 is there from the first day, 2 and 3 are introduced when they become useful.
 */
class Menu
{
    public static function farm(): array
    {
        return [
            'Home' => ['home', [
                ['/admin', 'Today', null, 'sun', null, 1, 'Start here each morning: alerts, reminders, jobs due and how each batch is doing.'],
                ['/admin/enterprises', 'My enterprises', null, 'sprout', 'batches', 1, 'Choose what you farm and start a batch, herd or field. Its calendar and records are set up for you.'],
                ['/admin/say', 'Say it', null, 'chat', 'say', 1, 'Say or type what happened, such as "collected 42 eggs". It becomes records, and you check them first.'],
                ['/admin/doctor', 'Doctor', 'doctor', 'camera', 'doctor', 1, 'Photograph a sick plant or animal. You get the likely cause, how sure it is, and what to do first.'],
                ['/admin/weather', 'Weather', null, 'rain', 'weather', 1, 'The days ahead for what you farm: what is in danger, when to spray, water and plant, and what to do about it.'],
                ['/admin/fires', 'Fires near you', null, 'heat', 'fires', 2, 'Fires that satellites saw near your farm in the last day, how far, and if the wind blows to you.'],
                ['/admin/insights', 'Insights', null, 'star', 'insights', 1, 'What your records say about money, growth, harvest and losses, and what to do about each.'],
                ['/admin/advisor', 'Profit adviser', 'finance', 'chart', 'advisor', 2, 'Ask about your own farm in plain words, or get a costed plan before you spend.'],
                ['/admin/community', 'Community', null, 'chat', 'community', 1, 'Ask, share photos and learn from people who farm the same animals and crops.'],
                ['/admin/store', 'Store', null, 'store', 'store', 1, 'Order feed, medicine and equipment at member prices. Deliveries go into your stock and accounts.'],
            ]],
            'Grow' => ['sprout', [
                ['/admin/health', 'Treatments and sprays', 'production', 'drop', 'health', 1, 'Every vaccine, dip, spray and check for what you farm: the dose, the day, and a tick when it is done.'],
                ['/admin/feeding', 'Feeding guides', null, 'book', 'feeding', 1, 'What to feed, how much and when, for the number of animals you have.'],
                ['/admin/season', 'Farming year', null, 'calendar', 'season', 1, 'The jobs that matter this month, for what you farm.'],
                ['/admin/m/reminders', 'Reminders', 'production', 'bell', 'm.reminders', 1, 'Set times for feeding, water and medicine. The phone app rings even with no signal.'],
                ['/admin/m/tasks', 'Tasks', 'production', 'check', 'm.tasks', 1, 'Every job with a date. Give a job to a worker and see when it is done.'],
                ['/admin/m/harvests', 'Harvests', 'production', 'wheat', 'm.harvests', 2, 'Weigh what you pick, and what you lose and why. Harvests can go straight into stock.'],
                ['/admin/m/treatments', 'Treatment history', 'production', 'book', 'm.treatments', 2, 'Every medicine and spray you gave. Sales are blocked until it is safe to sell.'],
                ['/admin/m/animals', 'Animal register', 'production', 'paw', 'm.animals', 2, 'One record for each animal: tag, parents, weights and treatments.'],
                ['/admin/m/animal-events', 'Animal events', 'production', 'clock', 'm.animal-events', 3, 'Weights, matings, births, deaths and movements for single animals.'],
                ['/admin/m/plots', 'Fields and houses', 'production', 'home', 'm.plots', 2, 'Name your fields, houses and kraals, so you can compare them.'],
                ['/admin/satellite', 'Fields from above', null, 'search', 'satellite', 2, 'Satellite pictures of your fields every few days. See which part is weaker before you notice it on foot.'],
                ['/admin/soil', 'Soil and lime', null, 'sprout', 'soil', 1, 'How acid your land is, what plant food it is short of, and how much lime to give.'],
                ['/admin/prices', 'Food prices', null, 'store', 'prices', 1, 'What food costs in towns near you, and the months in which it sells dearest.'],
                ['/admin/m/market-prices', 'My market prices', 'production', 'chart', 'm.market-prices', 2, 'Note prices at each market. You see what is left after transport and spoilage.'],
            ]],
            'Stock' => ['box', [
                ['/admin/stock', 'Stock', 'stock', 'box', 'stock', 2, 'What is in the store room now, and what was used on which batch.'],
                ['/admin/m/items', 'Stock items', 'stock', 'sliders', 'm.items', 2, 'The list of things you keep, with a level that warns you to reorder.'],
                ['/admin/m/recipes', 'Recipes', 'stock', 'book', 'm.recipes', 2, 'Mix your own feed and know its true cost for each kilogram.'],
                ['/admin/ration', 'Ration optimiser', 'stock', 'calc', 'ration', 3, 'Finds the cheapest feed mix that still meets every nutrient need.'],
            ]],
            'Sell' => ['store', [
                ['/admin/market', 'For sale', 'market', 'store', 'market', 1, 'Put animals, eggs, milk or crops up for sale. Buyers see your photos, your price and proof from your records.'],
                ['/admin/market/orders', 'Market orders', 'market', 'truck', 'market', 2, 'What buyers asked for: agree, offer another price, hand over and write it in your books.'],
                ['/admin/market/chats', 'Messages', 'market', 'chat', 'market', 2, 'Questions from buyers, and your answers.'],
                ['/admin/market/wanted', 'What buyers look for', 'market', 'search', 'market', 2, 'Buyers say what they need. Answer with what you have.'],
                ['/admin/market/how', 'How I sell', 'market', 'sliders', 'market', 1, 'Your phone number, how you are paid, and where you deliver.'],
            ]],
            'Together' => ['together', [
                ['/admin/group-buying', 'Buy together', null, 'cart', 'group-buy', 1, 'Order feed, chicks or fertiliser with farms near you, and all get the price of a big order.'],
                ['/admin/trips', 'Share a trip', null, 'truck', 'trips', 1, 'Fill the lorry together and share the cost by what each one loads.'],
                ['/admin/experts', 'Vets and agronomists', null, 'phone', 'experts', 1, 'Book a visit or a call with someone near you, and let them see your records before they come.'],
                ['/admin/nearby', 'Disease near you', null, 'alert', 'nearby', 1, 'A warning when several farms around you report the same signs, and what to do that day.'],
                ['/admin/groups', 'Savings and co-ops', null, 'users', 'circles', 2, 'The book of your savings group or co-op: who saved, who borrowed, and what each one gets.'],
                ['/admin/lessons', 'Lessons', null, 'book', null, 1, 'Courses for every animal and crop: short lessons with drawings, questions and a certificate.'],
            ]],
            'Money' => ['wallet', [
                ['/admin/finance', 'Overview', 'finance', 'wallet', 'finance', 1, 'Write down money in and money out. Everything else in this section is worked out from it.'],
                ['/admin/receipts', 'Receipts', null, 'scan', 'receipts', 1, 'Photograph a receipt. Agriwyze AI reads it, you check it, and the cost is in your books.'],
                ['/admin/finance/invoices/sale', 'Sales', 'finance', 'up', 'sales', 2, 'Invoices for buyers, who has paid and who still owes you.'],
                ['/admin/finance/invoices/purchase', 'Purchases', 'finance', 'down', 'purchases', 2, 'Bills from suppliers. Items you buy go into stock.'],
                ['/admin/finance/reports/profit-and-loss', 'Reports', 'finance', 'chart', 'report.profit-and-loss', 2, 'Profit and loss, cash flow, margins by batch and more.'],
                ['/admin/m/contacts', 'Customers and suppliers', 'finance', 'users', 'm.contacts', 2, 'The people you buy from and sell to.'],
                ['/admin/m/budgets', 'Budgets', 'finance', 'sliders', 'm.budgets', 2, 'Set a budget for a batch and see where you go over.'],
                ['/admin/finance/forecast', 'Cash forecast', 'finance', 'clock', 'forecast', 2, 'The next 90 days of cash, and the date it would run out.'],
                ['/admin/farm-report', 'Loan and insurance report', 'settings', 'flag', 'farm-report', 2, 'Proof from your own records for a bank or insurer, with a link that you can stop.'],
                ['/admin/finance/recurring', 'Repeating invoices', 'finance', 'calendar', 'recurring', 3, 'Rent, wages or a weekly egg order, written for you each time.'],
                ['/admin/finance/bank', 'Bank statement', 'finance', 'box', 'bank-import', 3, 'Load a statement. Lines are matched to your entries, and new ones can be posted.'],
                ['/admin/finance/reconcile', 'Reconcile', 'finance', 'check', 'reconcile', 3, 'Check your books against the bank, to the cent.'],
                ['/admin/finance/journal', 'Journal', 'finance', 'book', 'journal', 3, 'Every entry in your accounts, for bookkeepers.'],
                ['/admin/finance/assets', 'Assets and wages', 'finance', 'home', 'assets', 3, 'Equipment and its loss in value, unpaid wages, and the worth of growing stock.'],
                ['/admin/m/accounts', 'Chart of accounts', 'finance', 'book', 'm.accounts', 3, 'The headings your money is sorted under.'],
                ['/admin/m/tax-rates', 'Tax rates', 'finance', 'calc', 'm.tax-rates', 3, 'VAT and other rates, with the date each one starts.'],
                ['/admin/rates', 'Exchange rates', 'finance', 'calc', 'rates', 2, 'Today\'s rates against your own money. They fill in by themselves on invoices.'],
                ['/admin/m/exchange-rates', 'My own rates', 'finance', 'calc', 'm.exchange-rates', 3, 'Rates you agreed yourself, for sales or bills in another currency.'],
            ]],
            'Team' => ['users', [
                ['/admin/m/workers', 'Workers', 'people', 'users', 'm.workers', 2, 'The people who work for you and what they earn.'],
                ['/admin/m/work-logs', 'Work log', 'people', 'clock', 'm.work-logs', 2, 'Days worked, charged to the right batch.'],
                ['/admin/devices', 'Devices', 'devices', 'bluetooth', 'devices', 3, 'Sensors and Bluetooth instruments, with their latest readings.'],
                ['/admin/m/alert-rules', 'Alert rules', 'devices', 'bell', 'm.alert-rules', 3, 'Get a warning when a house is too hot or ammonia is too high.'],
            ]],
            'Tools' => ['sliders', [
                ['/admin/builder', 'Farm builder', null, 'home', 'builder', 1, 'Design a poultry house, pond, kraal, field or orchard. You get the plan, the materials and the cost, and we can build it.'],
                ['/admin/tools', 'Calculators', null, 'calc', 'tools', 1, 'Quick answers: sell now or wait, break-even price, planting numbers and more.'],
                ['/admin/start', 'Getting started', null, 'flag', null, 1, 'Your setup steps, the guided tour and the tools you have not tried.'],
                ['/admin/guide', 'How to use it', null, 'book', null, 1, 'A guide to every tool, step by step, with drawings.'],
                ['/admin/support', 'Help tickets', null, 'chat', null, 1, 'Ask our team anything. We read every ticket and answer here.'],
                ['/admin/information', 'About our information', null, 'book', null, 1, 'Where our figures come from, and how your data is used.'],
                ['/admin/farms', 'Your farms', null, 'home', null, 1, 'Open another of your farms, or add one. Each stands on its own.'],
                ['/admin/notifications', 'Notifications', null, 'bell', null, 1, 'What happened on your farm and in the market, and what we may tell you on this phone or computer.'],
                ['/admin/emails', 'Emails', null, 'mail', null, 1, 'Your morning plan, reminders, warnings and weekly report by email: which ones, and at what time.'],
                ['/admin/settings', 'Settings', 'settings', 'sliders', null, 1, 'Farm details, and the people who may sign in.'],
                ['/admin/billing', 'Billing', 'settings', 'wallet', null, 1, 'Your package, what you have used, and payments.'],
            ]],
        ];
    }

    /** Links this person's role and package include, whatever their level. */
    public static function allowed(): array
    {
        $at = app(CurrentFarm::class);
        $can = app(Access::class);
        $out = [];
        foreach (self::farm() as $section => [$icon, $links]) {
            // Our own books need no crops and no shop.
            if ($at->farm->kind === 'platform' && ! in_array($section, ['Stock', 'Money', 'Team'], true)) {
                $links = array_filter($links, fn ($l) => in_array($l[0], ['/admin', '/admin/settings'], true));
            }
            $links = array_values(array_filter($links, fn ($l) => (! $l[2] || $at->allows($l[2])) && (! $l[4] || $can->has($l[4])) && ! ($l[0] === '/admin/billing' && $at->farm->kind === 'platform')));
            if ($links) {
                $out[$section] = [$icon, $links];
            }
        }

        return $out;
    }

    public static function platform(): array
    {
        return [
            'Home' => ['home', [
                ['/platform', 'Overview', null, 'chart', null, 1, 'Income, customers and what needs your attention today.'],
                ['/platform/start', 'Getting started', null, 'flag', null, 1, 'What to set up before you open to customers, and the guided tour.'],
            ]],
            'Customers' => ['users', [
                ['/platform/customers', 'Customers', null, 'users', null, 1, 'Every customer\'s instance: package, use, limits, pause or extend.'],
                ['/platform/tickets', 'Help tickets', null, 'mail', null, 1, 'Questions the AI could not answer, or that people sent to you. Answer them here.'],
                ['/platform/notifications', 'Notifications', null, 'bell', null, 1, 'New tickets, payments, orders and requests, also on your own phone or computer.'],
                ['/platform/market', 'Market', null, 'store', null, 1, 'What farms sell to buyers: reports, orders with a problem, and what to take down.'],
                ['/platform/together', 'Experts and groups', null, 'phone', null, 1, 'Vets and agronomists to check before farms can book them, and group orders and trips.'],
                ['/platform/lessons', 'Courses', null, 'book', null, 1, 'What a course costs, who bought one, and courses you give away.'],
                ['/platform/messages', 'Website messages', null, 'chat', null, 1, 'What visitors wrote on the Contact us page of the website.'],
                ['/platform/builds', 'Build requests', null, 'home', null, 1, 'Farm plans that customers want us to build. Send them a price here.'],
                ['/platform/payments', 'Payments', null, 'wallet', null, 1, 'Every payment. Approve bank transfers and mobile money here.'],
                ['/platform/reports', 'Reported posts', null, 'chat', null, 1, 'Community posts and comments that people have reported.'],
            ]],
            'Packages' => ['box', [
                ['/platform/packages', 'Packages', null, 'box', null, 1, 'Prices, and a switch or limit for every feature on the platform.'],
            ]],
            'Store' => ['store', [
                ['/platform/orders', 'Orders', null, 'truck', null, 1, 'Pack, check prescriptions, send and deliver.'],
                ['/platform/products', 'Products', null, 'store', null, 1, 'Feed, medicine and equipment, with your own brands and supplier goods.'],
                ['/platform/suppliers', 'Suppliers', null, 'users', null, 1, 'Commission, member discounts, paid partners and what you owe them.'],
            ]],
            'Money' => ['wallet', [
                ['/platform/books', 'Company books', null, 'book', null, 1, 'Your own full accounts: subscriptions, store sales, bills, tax and reports.'],
            ]],
            'Settings' => ['sliders', [
                ['/platform/settings', 'Settings', null, 'sliders', null, 1, 'Company details, the email address we send from, payment instructions, tax and who else is an administrator.'],
                ['/platform/connections', 'Connections', null, 'bluetooth', null, 1, 'Photo storage, notifications, WhatsApp and speech: the accounts of other services that we use.'],
                ['/platform/backups', 'Backups', null, 'box', null, 1, 'A copy of everything each night, and where the copy outside the server is kept.'],
            ]],
        ];
    }
}
