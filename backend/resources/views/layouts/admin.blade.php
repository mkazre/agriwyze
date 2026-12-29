@php($at = app(\App\Support\CurrentFarm::class))
@php($nav = [
    ['', [['/admin', 'Today', null], ['/admin/enterprises', 'My enterprises', null], ['/admin/doctor', 'Doctor', 'doctor'], ['/admin/advisor', 'Profit adviser', 'finance'], ['/admin/community', 'Community', null]]],
    ['Guidance', [['/admin/feeding', 'Feeding guides', null], ['/admin/season', 'Farming year', null], ['/admin/m/reminders', 'Reminders', 'production']]],
    ['Production', [['/admin/m/tasks', 'Tasks', 'production'], ['/admin/m/animals', 'Animal register', 'production'], ['/admin/m/animal-events', 'Animal events', 'production'], ['/admin/m/treatments', 'Treatments and sprays', 'production'], ['/admin/m/harvests', 'Harvests', 'production'], ['/admin/m/plots', 'Fields and houses', 'production'], ['/admin/m/market-prices', 'Market prices', 'production']]],
    ['Stock and recipes', [['/admin/stock', 'Stock', 'stock'], ['/admin/m/items', 'Stock items', 'stock'], ['/admin/m/recipes', 'Recipes', 'stock'], ['/admin/ration', 'Ration optimiser', 'stock']]],
    ['Money', [['/admin/finance', 'Overview', 'finance'], ['/admin/finance/invoices/sale', 'Sales', 'finance'], ['/admin/finance/invoices/purchase', 'Purchases', 'finance'], ['/admin/finance/journal', 'Journal', 'finance'], ['/admin/finance/reports/profit-and-loss', 'Reports', 'finance'], ['/admin/finance/reconcile', 'Reconcile', 'finance'], ['/admin/finance/assets', 'Assets and wages', 'finance'], ['/admin/m/budgets', 'Budgets', 'finance'], ['/admin/m/contacts', 'Customers and suppliers', 'finance'], ['/admin/m/accounts', 'Chart of accounts', 'finance'], ['/admin/m/tax-rates', 'Tax rates', 'finance'], ['/admin/m/exchange-rates', 'Exchange rates', 'finance']]],
    ['People and devices', [['/admin/m/workers', 'Workers', 'people'], ['/admin/m/work-logs', 'Work log', 'people'], ['/admin/devices', 'Devices', 'devices'], ['/admin/m/alert-rules', 'Alert rules', 'devices']]],
    ['', [['/admin/tools', 'Calculators', null], ['/admin/settings', 'Settings', 'settings']]],
])
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<title>@yield('title') - {{ config('farm.brand') }}</title>
<link rel="stylesheet" href="/css/app.css">
</head>
<body>
<div class="shell">
<nav class="side" aria-label="Main">
<a class="brand" href="/admin"><i aria-hidden="true">✦</i>{{ config('farm.brand') }}</a>
<div class="small" style="padding:0 10px">{{ $at->farm->name }}</div>
@foreach($nav as [$heading, $links])
@php($links = array_filter($links, fn ($l) => ! $l[2] || $at->allows($l[2])))
@if($links && $heading)<p>{{ $heading }}</p>@endif
@foreach($links as [$url, $text])<a class="nav" href="{{ $url }}" @if('/'.request()->path() === $url) aria-current="page" @endif>{{ $text }}</a>@endforeach
@endforeach
<form method="post" action="/logout" style="padding:14px 10px">@csrf<button class="btn sm alt">Sign out</button></form>
</nav>
<main class="main">
<div class="top"><div class="row"><button class="btn alt sm menu" aria-expanded="false">Menu</button><h1>@yield('title')</h1></div><div class="row">@yield('actions')</div></div>
@include('parts.messages')
@yield('body')
</main>
</div>
<script src="/js/app.js" defer></script>
</body>
</html>
