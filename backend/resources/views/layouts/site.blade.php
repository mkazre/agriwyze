<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>@yield('title') - {{ config('farm.brand') }}</title><meta name="description" content="@yield('description', 'Farm records, accounts, plant and animal diagnosis and device readings in one place.')">
<link rel="preload" href="/fonts/manrope.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="/css/app.css">
</head>
<body>
<header class="wrap bar"><a class="brand" href="/">@include('parts.mark'){{ config('farm.brand') }}</a><nav aria-label="Main"><a href="/#enterprises">What you can farm</a><a href="/feeding">Feeding guides</a><a href="/seasons">Farming year</a><a href="/#tools">Free calculators</a><a href="/features">Features</a><a class="btn" href="{{ auth()->check() ? '/admin' : '/login' }}">{{ auth()->check() ? 'Open my farm' : 'Sign in' }}</a></nav></header>
@yield('body')
<footer class="foot"><div class="wrap">{{ config('farm.brand') }}. {{ config('farm.tagline') }}.</div></footer>
<script src="/js/app.js" defer></script>
</body>
</html>
