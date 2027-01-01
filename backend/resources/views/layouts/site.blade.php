@php($main = fn ($p) => \App\Support\Instance::central($p))
@php($plain = request()->attributes->has('farm') || request()->is('admin/welcome'))
@php($set = \App\Models\PlatformSetting::site())
@php($in = auth()->check())
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>@yield('title') - {{ config('farm.brand') }}</title><meta name="description" content="@yield('description', 'Farm records, accounts, plant and animal diagnosis and device readings in one place.')">
<meta name="csrf" content="{{ csrf_token() }}"><meta name="theme-color" content="#0b6b45">
<meta property="og:title" content="@yield('title') - {{ config('farm.brand') }}"><meta property="og:description" content="@yield('description', 'Farm records, accounts, plant and animal diagnosis and device readings in one place.')"><meta property="og:image" content="{{ $main('/img/share.png') }}"><meta property="og:type" content="website">
<link rel="icon" href="/favicon.png"><link rel="apple-touch-icon" href="/apple-touch-icon.png">
<link rel="preload" href="/fonts/manrope.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="{{ asset_v('css/app.css') }}"><link rel="stylesheet" href="{{ asset_v('css/site.css') }}">
</head>
<body class="site">
<a class="skip" href="#content">Skip to content</a>
<header class="sitebar"><div class="wrap"><a class="brand" href="{{ $main('/') }}">@include('parts.logo')</a>
@unless($plain)<button type="button" class="sitemenu" aria-expanded="false" aria-controls="sitenav" aria-label="Menu">{{ icon('menu', 24) }}</button>
<nav id="sitenav" aria-label="Main">@foreach(config('inside') as $p)<a href="{{ $p['path'] }}" @if(request()->is(ltrim($p['path'], '/'))) aria-current="page" @endif>{{ $p['name'] }}</a>@endforeach
<a href="/market" @if(request()->is('market*')) aria-current="page" @endif>Market</a><a href="/store" @if(request()->is('store')) aria-current="page" @endif>Store</a><a href="/packages" @if(request()->is('packages')) aria-current="page" @endif>Prices</a><a href="/contact" @if(request()->is('contact')) aria-current="page" @endif>Contact</a>
<span class="siteacts">@if($in)<a class="btn" href="/admin">Open my farm</a>@else<a class="btn alt" href="/login">Sign in</a><a class="btn gold" href="/register">Start free</a>@endif</span></nav>@endunless</div></header>
<div id="content">@yield('body')</div>
<footer class="sitefoot"><div class="wrap">
<div class="footgrid"><div class="about"><a href="{{ $main('/') }}">@include('parts.logo', ['tone' => 'white', 'w' => 170])</a><p>The plan, the reminders and the records for farms that feed a family and farms that are a business.</p>@unless($plain || $in)<a class="btn gold" href="/register">Create my farm</a>@endunless</div>
<nav aria-label="What is inside"><h2>What is inside</h2>@foreach(config('inside') as $p)<a href="{{ $main($p['path']) }}">{{ $p['name'] }}</a>@endforeach<a href="{{ $main('/market') }}">Market: buy from farms</a><a href="{{ $main('/store') }}">Farm store</a></nav>
<nav aria-label="Agriwyze"><h2>{{ config('farm.brand') }}</h2><a href="{{ $main('/#who') }}">For families</a><a href="{{ $main('/#who') }}">For business</a><a href="{{ $main('/packages') }}">Packages and prices</a><a href="{{ $main('/how-to') }}">How to use it</a><a href="{{ $main('/information') }}">About our information</a><a href="{{ $main('/contact') }}">Contact us</a><a href="{{ $main('/privacy') }}">Privacy policy</a><a href="{{ $main('/terms') }}">Terms of use</a></nav>
<div><h2>Talk to us</h2><ul class="reach">@include('parts.reach', ['size' => 18])</ul></div></div>
<div class="footend"><span>© {{ now()->year }} {{ $set['company'] ?: config('farm.brand') }}. All rights reserved.</span><span>Built in Zimbabwe. Works anywhere.</span></div>
</div></footer>
<script src="{{ asset_v('js/app.js') }}" defer></script>
</body>
</html>
