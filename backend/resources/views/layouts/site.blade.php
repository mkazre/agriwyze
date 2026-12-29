<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>@yield('title') - {{ config('farm.brand') }}</title><meta name="description" content="@yield('description', 'Farm records, accounts, plant and animal diagnosis and device readings in one place.')">
<meta name="csrf" content="{{ csrf_token() }}">
<link rel="icon" href="/favicon.png"><link rel="apple-touch-icon" href="/apple-touch-icon.png">
<link rel="preload" href="/fonts/manrope.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="/css/app.css">
</head>
<body>
@php($main = fn ($p) => \App\Support\Instance::central($p))
<header class="wrap bar"><a class="brand" href="{{ $main('/') }}">@include('parts.mark'){{ config('farm.brand') }}</a>@unless(request()->attributes->has('farm') || request()->is('admin/welcome'))<nav aria-label="Main"><a href="/#who">For families</a><a href="/#who">For business</a><a href="/packages">Prices</a><a href="/store">Store</a><a href="/feeding">Feeding guides</a><a href="/seasons">Farming year</a><a href="/builder">Farm builder</a><a href="/#tools">Calculators</a><a class="btn" href="{{ auth()->check() ? '/admin' : '/login' }}">{{ auth()->check() ? 'Open my farm' : 'Sign in' }}</a></nav>@endunless</header>
@yield('body')
<footer class="foot"><div class="wrap">{{ config('farm.brand') }}. {{ config('farm.tagline') }}. <a href="{{ $main('/information') }}">About our information</a></div></footer>
@hasSection('explains')<dialog class="helper" data-url="/explain" aria-labelledby="help-title">
<div class="row between"><h2 id="help-title">Help</h2><button type="button" class="btn sm alt" data-close>Close</button></div>
<p class="asked small muted"></p><div class="explain"></div><div class="talk"></div>
<p class="small">With a farm account you can also ask Agriwyze AI, or send our team a help ticket. <a href="{{ $main('/register') }}">Start free</a></p>
</dialog>@endif
<script src="/js/app.js" defer></script>
</body>
</html>
