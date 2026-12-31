<?php

return [
    'brand' => env('FARM_BRAND', 'Agriwyze'),
    // Customers' own addresses: name.domain. Turn off to run everything on one address.
    'domain' => env('APP_DOMAIN', parse_url(env('APP_URL', 'http://localhost'), PHP_URL_HOST)),
    'subdomains' => (bool) env('FARM_SUBDOMAINS', true),
    // Only read once, when the app is set up and has no super admin yet.
    'admin' => ['email' => env('ADMIN_EMAIL'), 'password' => env('ADMIN_PASSWORD')],

    'purposes' => ['home' => 'Mostly to feed my family', 'market' => 'To sell and make a profit', 'both' => 'Both'],
    'experience' => ['new' => 'I am new to this. Explain things to me', 'experienced' => 'I am experienced. Keep it short'],
    'tagline' => 'Farm for profit',

    // What each role may open. "*" means everything.
    'roles' => [
        'owner' => ['*'],
        'manager' => ['market', 'production', 'stock', 'people', 'devices', 'doctor', 'finance'],
        'accountant' => ['market', 'finance', 'stock'],
        'vet' => ['production', 'doctor'],
        'worker' => ['production', 'doctor'],
    ],

    'ai' => [
        'model' => env('CLAUDE_MODEL', 'claude-opus-5-6'),
        'effort' => env('CLAUDE_EFFORT', 'medium'),
    ],

    // Suspicion of any of these always escalates to the state veterinary or
    // plant-health service, whatever the AI's own urgency rating says.
    'notifiable' => [
        'foot and mouth', 'foot-and-mouth', 'anthrax', 'newcastle', 'avian influenza', 'highly pathogenic',
        'african swine fever', 'peste des petits', 'contagious bovine pleuropneumonia', 'rabies', 'brucellosis',
        'theileriosis', 'january disease', 'lumpy skin', 'rift valley', 'sheep pox', 'goat pox', 'sheeppox', 'goatpox',
        'maize lethal necrosis', 'banana bunchy top', 'citrus greening', 'huanglongbing', 'tuta absoluta', 'tropical race 4',
    ],

    // code => [name, type, group]
    'chart_of_accounts' => [
        '1000' => ['Cash on hand (USD)', 'asset', 'cash'],
        '1010' => ['Bank account', 'asset', 'cash'],
        '1020' => ['Mobile money', 'asset', 'cash'],
        '1100' => ['Accounts receivable', 'asset', 'receivable'],
        '1200' => ['Inventory', 'asset', 'inventory'],
        '1300' => ['VAT input', 'asset', 'tax'],
        '1400' => ['Biological assets', 'asset', 'biological'],
        '1500' => ['Equipment and buildings', 'asset', 'fixed'],
        '1590' => ['Accumulated depreciation', 'asset', 'fixed'],
        '2000' => ['Accounts payable', 'liability', 'payable'],
        '2100' => ['VAT output', 'liability', 'tax'],
        '2200' => ['Wages payable', 'liability', 'payroll'],
        '2500' => ['Loans', 'liability', 'loan'],
        '3000' => ['Owner capital', 'equity', 'capital'],
        '3200' => ['Owner drawings', 'equity', 'capital'],
        '4000' => ['Crop and produce sales', 'income', 'sales'],
        '4010' => ['Livestock and poultry sales', 'income', 'sales'],
        '4020' => ['Milk sales', 'income', 'sales'],
        '4030' => ['Egg sales', 'income', 'sales'],
        '4090' => ['Manure and by-product sales', 'income', 'sales'],
        '4100' => ['Other income', 'income', 'other'],
        '4200' => ['Fair value change: biological assets', 'income', 'fair_value'],
        '4300' => ['Exchange gains and losses', 'income', 'fx'],
        '5000' => ['Feed', 'expense', 'direct'],
        '5010' => ['Chicks and stock purchases', 'expense', 'direct'],
        '5020' => ['Seed and seedlings', 'expense', 'direct'],
        '5030' => ['Fertiliser and manure', 'expense', 'direct'],
        '5040' => ['Crop chemicals', 'expense', 'direct'],
        '5050' => ['Veterinary and medicine', 'expense', 'direct'],
        '5060' => ['Fuel and energy', 'expense', 'direct'],
        '5070' => ['Labour', 'expense', 'direct'],
        '5080' => ['Packaging', 'expense', 'direct'],
        '5090' => ['Transport and market fees', 'expense', 'direct'],
        '5100' => ['Water and irrigation', 'expense', 'direct'],
        '5200' => ['Cost of stock sold', 'expense', 'direct'],
        '5300' => ['Stock losses and adjustments', 'expense', 'direct'],
        '6000' => ['Repairs and maintenance', 'expense', 'overhead'],
        '6010' => ['Utilities and communication', 'expense', 'overhead'],
        '6020' => ['Administration', 'expense', 'overhead'],
        '6030' => ['Depreciation', 'expense', 'overhead'],
        '6040' => ['Interest', 'expense', 'overhead'],
        '6050' => ['Bank and mobile money charges', 'expense', 'overhead'],
        '6060' => ['Land rent and levies', 'expense', 'overhead'],
    ],

    'item_expense' => [
        'feed' => '5000', 'seed' => '5020', 'fertiliser' => '5030', 'chemical' => '5040', 'medicine' => '5050',
        'packaging' => '5080', 'fuel' => '5060', 'produce' => '5200', 'other' => '6020',
    ],
];
