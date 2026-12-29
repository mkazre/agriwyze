@php
    $at = app(\App\Support\CurrentFarm::class);
    $nav = [
    'Home' => ['home', [['/admin', 'Today', null, 'sun'], ['/admin/enterprises', 'My enterprises', null, 'sprout'], ['/admin/doctor', 'Doctor', 'doctor', 'camera'], ['/admin/advisor', 'Profit adviser', 'finance', 'chart'], ['/admin/community', 'Community', null, 'chat']]],
    'Grow' => ['sprout', [['/admin/feeding', 'Feeding guides', null, 'book'], ['/admin/season', 'Farming year', null, 'calendar'], ['/admin/m/reminders', 'Reminders', 'production', 'bell'], ['/admin/m/tasks', 'Tasks', 'production', 'check'], ['/admin/m/animals', 'Animal register', 'production', 'paw'], ['/admin/m/animal-events', 'Animal events', 'production', 'clock'], ['/admin/m/treatments', 'Treatments and sprays', 'production', 'drop'], ['/admin/m/harvests', 'Harvests', 'production', 'wheat'], ['/admin/m/plots', 'Fields and houses', 'production', 'home'], ['/admin/m/market-prices', 'Market prices', 'production', 'chart']]],
    'Stock' => ['box', [['/admin/stock', 'Stock', 'stock', 'box'], ['/admin/m/items', 'Stock items', 'stock', 'sliders'], ['/admin/m/recipes', 'Recipes', 'stock', 'book'], ['/admin/ration', 'Ration optimiser', 'stock', 'calc']]],
    'Money' => ['wallet', [['/admin/finance', 'Overview', 'finance', 'wallet'], ['/admin/finance/invoices/sale', 'Sales', 'finance', 'up'], ['/admin/finance/invoices/purchase', 'Purchases', 'finance', 'down'], ['/admin/finance/journal', 'Journal', 'finance', 'book'], ['/admin/finance/reports/profit-and-loss', 'Reports', 'finance', 'chart'], ['/admin/finance/reconcile', 'Reconcile', 'finance', 'check'], ['/admin/finance/assets', 'Assets and wages', 'finance', 'home'], ['/admin/m/budgets', 'Budgets', 'finance', 'sliders'], ['/admin/m/contacts', 'Customers and suppliers', 'finance', 'users'], ['/admin/m/accounts', 'Chart of accounts', 'finance', 'book'], ['/admin/m/tax-rates', 'Tax rates', 'finance', 'calc'], ['/admin/m/exchange-rates', 'Exchange rates', 'finance', 'calc']]],
    'Team' => ['users', [['/admin/m/workers', 'Workers', 'people', 'users'], ['/admin/m/work-logs', 'Work log', 'people', 'clock'], ['/admin/devices', 'Devices', 'devices', 'bluetooth'], ['/admin/m/alert-rules', 'Alert rules', 'devices', 'bell']]],
    'Tools' => ['sliders', [['/admin/tools', 'Calculators', null, 'calc'], ['/admin/settings', 'Settings', 'settings', 'sliders']]],
];
    $nav = collect($nav)->map(fn ($s) => [$s[0], array_values(array_filter($s[1], fn ($l) => ! $l[2] || $at->allows($l[2])))])->filter(fn ($s) => $s[1]);
    $path = '/'.request()->path();
    // Pages that have no menu link of their own belong under one that does.
    $seek = str_starts_with($path, '/admin/cycles') ? '/admin/enterprises' : (str_starts_with($path, '/admin/finance/invoice/') ? '/admin/finance' : $path);
    $match = $nav->flatMap(fn ($s) => $s[1])->pluck(0)->filter(fn ($u) => $seek === $u || ($u !== '/admin' && str_starts_with($seek, $u.'/')))->sortByDesc(fn ($u) => strlen($u))->first();
    $here = $nav->search(fn ($s) => in_array($match, array_column($s[1], 0))) ?: 'Home';
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<title>@yield('title') - {{ config('farm.brand') }}</title>
<link rel="preload" href="/fonts/manrope.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="/css/app.css">
</head>
<body>
<a class="skip" href="#content">Skip to content</a>
<div class="shell">
<div class="side" id="menu">
<nav class="rail" aria-label="Sections">
<a class="brand" href="/admin" aria-label="{{ config('farm.brand') }}, Today">@include('parts.mark')</a>
@foreach($nav as $name => [$glyph, $links])<a href="{{ $links[0][0] }}" data-section="{{ $name }}" @class(['on' => $name === $here])>{{ icon($glyph, 22) }}<span>{{ $name }}</span></a>@endforeach
</nav>
<nav class="panel" aria-label="Menu">
<p class="farm">{{ $at->farm->name }}</p>
@foreach($nav as $name => [$glyph, $links])
<div class="group @if($name === $here) on @endif" data-group="{{ $name }}"><h2>{{ $name }}</h2>
@foreach($links as [$url, $text, $area, $ic])<a class="nav" href="{{ $url }}" @if($url === $match) aria-current="page" @endif>{{ icon($ic, 18) }}<span>{{ $text }}</span></a>@endforeach
</div>
@endforeach
<form method="post" action="/logout" class="signout">@csrf<button class="btn sm alt">{{ icon('logout', 16) }} Sign out</button></form>
</nav>
</div>
<main class="main" id="content">
<div class="top"><div class="row"><button class="btn alt sm menu" aria-expanded="false" aria-controls="menu">{{ icon('menu', 18) }} Menu</button><h1>@yield('title')</h1></div><div class="row"><button type="button" class="btn alt jump" data-jump hidden>{{ icon('search', 18) }} <span>Search or jump to…</span> <kbd>Ctrl K</kbd></button>@yield('actions')</div></div>
@include('parts.messages')
@yield('body')
</main>
</div>
<dialog class="finder" aria-label="Jump to a page"><input type="search" placeholder="Type a page name" aria-label="Page name"><ul></ul></dialog>
<script src="/js/app.js" defer></script>
</body>
</html>
