@php($me = auth()->user())
@php($farms = $me ? $me->farms()->count() : 0)
@php($news = $me ? \App\Models\Bell::where('user_id', $me->id)->whereNull('farm_id')->whereNull('read_at')->count() : 0)
@php($chats = $me ? \App\Models\MarketChat::of($me)->where('new_buyer', true)->count() : 0)
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="csrf" content="{{ csrf_token() }}"><meta name="theme-color" content="#0b6b45">@if(request()->is('buyer*'))<meta name="robots" content="noindex">@endif
<title>@yield('title') - {{ config('farm.brand') }}</title><meta name="description" content="@yield('description', 'Buy animals, eggs, milk, crops and fruit straight from the farm. Offer a price, order ahead, and pay the farmer directly.')">
<meta property="og:title" content="@yield('title')"><meta property="og:image" content="@yield('image', \App\Support\Instance::central('/img/share.png'))"><meta property="og:type" content="website">
<link rel="icon" href="/favicon.png"><link rel="apple-touch-icon" href="/apple-touch-icon.png"><link rel="manifest" href="/site.webmanifest">
<link rel="preload" href="/fonts/manrope.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="{{ asset_v('css/app.css') }}"><link rel="stylesheet" href="{{ asset_v('css/site.css') }}">
</head>
<body class="site shop">
<a class="skip" href="#content">Skip to content</a>
<header class="sitebar"><div class="wrap"><a class="brand" href="/market">@include('parts.logo')</a>
<button type="button" class="sitemenu" aria-expanded="false" aria-controls="sitenav" aria-label="Menu">{{ icon('menu', 24) }}</button>
<nav id="sitenav" aria-label="Main"><a href="/market" @if(request()->is('market', 'market/*')) aria-current="page" @endif>Market</a>
@if($me)@foreach(['orders' => 'My orders', 'chats' => 'Messages', 'saved' => 'Saved and wanted'] as $k => $n)<a href="/buyer/{{ $k }}" @if(request()->is("buyer/$k*")) aria-current="page" @endif>{{ $n }}@if($k === 'chats' && $chats) <b class="dot">{{ $chats }}</b>@endif</a>@endforeach
<a href="/buyer/notifications" @if(request()->is('buyer/notifications')) aria-current="page" @endif>News @if($news)<b class="dot">{{ min($news, 99) }}</b>@endif</a><a href="/buyer" @if(request()->is('buyer')) aria-current="page" @endif>Account</a>@endif
<span class="siteacts">@if($farms)<a class="btn" href="/admin">Open my farm</a>@elseif(! $me)<a class="btn alt" href="/login">Sign in</a><a class="btn gold" href="/market/join">Buy from farms</a>@endif</span></nav></div></header>
<main class="wrap shopmain" id="content">
<div class="top"><div class="row"><h1>@yield('title')</h1></div><div class="row">@yield('actions')</div></div>
@include('parts.messages')
@if($me && ! $me->email_verified_at)<div class="note warn row between"><span><strong>Confirm your email.</strong> We sent a link to {{ $me->email }}. Open it, then you can order.</span><form method="post" action="/confirm-again" data-any>@csrf<button class="btn sm alt">Send it again</button></form></div>@endif
@yield('body')
</main>
<footer class="sitefoot"><div class="wrap"><div class="footend"><span>© {{ now()->year }} {{ config('farm.brand') }}. You buy from the farm and pay the farm. We bring you together.</span><span><a href="/terms">Terms</a>, <a href="/privacy">privacy</a>, <a href="/contact">contact</a></span></div></div></footer>
<script src="{{ asset_v('js/app.js') }}" defer></script>
</body>
</html>
