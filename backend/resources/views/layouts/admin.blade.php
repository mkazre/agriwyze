@php
    $platform = request()->is('platform*');
    $at = app(\App\Support\CurrentFarm::class);
    $journey = app(\App\Support\Journey::class);
    $me = auth()->user();
    // The farm menu grows with the person. Tools still waiting are listed under Getting started.
    [$nav, $waiting] = $platform ? [\App\Support\Menu::platform(), 0] : $journey->menu($me);
    $nav = collect($nav);
    $home = $platform ? '/platform' : '/admin';
    $path = '/'.request()->path();
    // Pages that have no menu link of their own belong under one that does.
    $seek = str_starts_with($path, '/admin/cycles') ? '/admin/enterprises' : (str_starts_with($path, '/admin/finance/invoice/') ? '/admin/finance' : (str_starts_with($path, '/admin/bookings/') ? '/admin/experts' : $path));
    $match = $nav->flatMap(fn ($s) => $s[1])->pluck(0)->filter(fn ($u) => $seek === $u || ($u !== $home && str_starts_with($seek, $u.'/')))->sortByDesc(fn ($u) => strlen($u))->first();
    $here = $nav->search(fn ($s) => in_array($match, array_column($s[1], 0))) ?: 'Home';
    $stop = request()->query('tour') ? $journey->stop($me, (string) request()->query('tour'), $platform) : null;
    $sub = $platform || $at->farm?->kind === 'platform' ? null : app(\App\Support\Access::class)->subscription();
    $state = $sub?->state();
    $answers = $platform ? 0 : \App\Models\Ticket::where('farm_id', $at->id())->where('user_id', $me->id)->where('unread', true)->count();
    $others = $platform ? collect() : $me->farms()->orderBy('farms.id')->get()->where('id', '!=', $at->id());
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><meta name="csrf" content="{{ csrf_token() }}">@unless($platform)<meta name="farm" content="{{ $at->id() }}">@endunless
<title>@yield('title') - {{ config('farm.brand') }}</title>
<link rel="icon" href="/favicon.png"><link rel="apple-touch-icon" href="/apple-touch-icon.png"><link rel="manifest" href="/site.webmanifest">
<link rel="preload" href="/fonts/manrope.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="{{ asset_v('css/app.css') }}">
</head>
<body>
<a class="skip" href="#content">Skip to content</a>
<div class="shell">
<div class="side" id="menu">
<nav class="rail" aria-label="Sections">
<a class="brand" href="{{ $home }}" aria-label="{{ config('farm.brand') }}, home">@include('parts.mark', ['size' => 44])</a>
@foreach($nav as $name => [$glyph, $links])<a href="{{ $links[0][0] }}" data-section="{{ $name }}" @class(['on' => $name === $here])>{{ icon($glyph, 22) }}<span>{{ $name }}</span></a>@endforeach
</nav>
<nav class="panel" aria-label="Menu">
@if($others->isNotEmpty())<details class="farms"><summary aria-label="{{ $at->farm->name }}. Change farm">{{ $at->farm->name }}</summary>@foreach($others as $o)<form method="post" action="/admin/farms/{{ $o->id }}/open" data-any>@csrf<button>{{ icon('home', 16) }} {{ $o->name }}</button></form>@endforeach<a href="/admin/farms">All your farms</a></details>@else<p class="farm">{{ $platform ? config('farm.brand').' administration' : $at->farm->name }}</p>@endif
@foreach($nav as $name => [$glyph, $links])
<div class="group @if($name === $here) on @endif" data-group="{{ $name }}"><h2>{{ $name }}</h2>
@foreach($links as [$url, $text, $area, $ic])<a class="nav" href="{{ $url }}" @if($url === $match) aria-current="page" @endif>{{ icon($ic, 18) }}<span>{{ $text }}</span>@if($url === '/admin/support' && $answers)<b class="dot">{{ $answers }}</b>@endif</a>@endforeach
</div>
@endforeach
<div class="signout">
@if($waiting)<a class="small" href="/admin/start#more">{{ $waiting }} more tools for later</a>@endif
@unless($platform)<a class="small" href="/market">Buy from other farms</a>@endunless
@if(! $platform && $me->is_super && ! \App\Support\Instance::on())<a class="small" href="/platform">Administration</a>@endif
<form method="post" action="/logout">@csrf<button class="btn sm alt">{{ icon('logout', 16) }} Sign out</button></form></div>
</nav>
</div>
<main class="main" id="content">
<div class="top"><div class="row"><button class="btn alt sm menu" aria-expanded="false" aria-controls="menu">{{ icon('menu', 18) }} Menu</button><h1>@yield('title')</h1></div><div class="row">@php($news = \App\Models\Bell::shown($me->id)->whereNull('read_at')->count())<a class="btn alt bell" href="{{ $home }}/notifications" aria-label="Notifications{{ $news ? ", $news new" : '' }}">{{ icon('bell', 18) }}@if($news)<b class="dot">{{ min($news, 99) }}</b>@endif</a><button type="button" class="btn alt jump" data-jump hidden>{{ icon('search', 18) }} <span>Search or jump to…</span> <kbd>Ctrl K</kbd></button>@yield('actions')</div></div>
@include('parts.messages')
@if(! $platform && ! $me->email_verified_at)<div class="note warn row between"><span><strong>Confirm your email.</strong> We sent a link to {{ $me->email }}. Until you open it, no plans or reports are emailed.</span><form method="post" action="/confirm-again" data-any>@csrf<button class="btn sm alt">Send it again</button></form></div>@endif
@if($state === 'ended')<div class="note bad row between"><span><strong>Your subscription has ended.</strong> You can read everything, but not add to it.</span>@if($at->allows('settings'))<a class="btn sm" href="/admin/billing">Choose a package</a>@endif</div>
@elseif($state === 'grace')<div class="note warn row between"><span><strong>Your payment is due.</strong> Pay now to keep working without a break.</span>@if($at->allows('settings'))<a class="btn sm" href="/admin/billing">Pay</a>@endif</div>
@elseif($state === 'trial' && $at->allows('settings') && $sub->trial_ends_at->diffInDays(now(), true) <= 7)<div class="note row between"><span>Your free trial ends on {{ $sub->trial_ends_at->format('j F') }}.</span><a class="btn sm alt" href="/admin/billing">See packages</a></div>@endif
@if($answers && $path === '/admin')<div class="note row between"><span>{{ icon('chat') }} Our team has answered your question.</span><a class="btn sm" href="/admin/support">Read it</a></div>@endif
@yield('body')
</main>
</div>
@if($stop)<aside class="tour" role="dialog" aria-label="Guided tour" data-url="{{ $stop['url'] }}">
<div class="row between"><span class="small">{{ $stop['do'] ? 'Set this up first' : 'Guided tour' }}, {{ $stop['at'] }} of {{ $stop['of'] }}</span><form method="post" action="{{ $platform ? '/platform/tour-done' : '/admin/journey' }}">@csrf<input type="hidden" name="do" value="tour-done"><button class="link">End tour</button></form></div>
<div class="meter" aria-hidden="true"><i style="width:{{ round($stop['at'] / $stop['of'] * 100) }}%"></i></div>
<h2>{{ $stop['title'] }}</h2><p>{{ $stop['body'] }}</p>
@if($stop['do'])<p class="small">Do this on the page now, then press Next. You can also skip it for now.</p>@endif
<div class="row">@if($stop['back'])<a class="btn sm dark" href="{{ $stop['back'] }}">Back</a>@endif @if($stop['next'])<a class="btn sm gold" href="{{ $stop['next'] }}">Next {{ icon('arrow', 16) }}</a>@else<form method="post" action="{{ $platform ? '/platform/tour-done' : '/admin/journey' }}">@csrf<input type="hidden" name="do" value="tour-done"><button class="btn sm gold">Finish</button></form>@endif</div>
</aside>@endif
<dialog class="finder" aria-label="Jump to a page"><input type="search" placeholder="Type a page name" aria-label="Page name"><ul></ul></dialog>
@unless($platform)<dialog class="helper" aria-labelledby="help-title">
<div class="row between"><h2 id="help-title">Help</h2><button type="button" class="btn sm alt" data-close>Close</button></div>
<p class="asked small muted"></p><div class="explain"></div>
<div class="talk" aria-live="polite"></div>
@if(app(\App\Support\Access::class)->has('help.chat'))<form class="ask"><label>Still not clear? Ask Agriwyze AI<textarea name="question" required maxlength="1000" placeholder="Type your question in your own words"></textarea></label><button class="btn">Ask Agriwyze AI</button></form>@endif
<form class="ticket" method="post" action="/admin/support" hidden>@csrf<input type="hidden" name="about"><input type="hidden" name="thread"><label>Ask our team<textarea name="body" required maxlength="5000" placeholder="Tell us what you need. A person will read it and answer you here."></textarea></label><button class="btn">Send help ticket</button></form>
<p class="small"><button type="button" class="link" data-ticket>Send a help ticket to our team instead</button></p>
</dialog>@endunless
<script src="{{ asset_v('js/app.js') }}" defer></script>
</body>
</html>
