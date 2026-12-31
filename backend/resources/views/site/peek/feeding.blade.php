@php($p = app(\App\Services\FeedPlan::class)->make('layers', ['heads' => 50]))
@php($hens = collect($p['groups'])->firstWhere('count', '>', 0))
<h2>Fifty laying hens, today</h2><p class="muted">One day from one guide. Yours is made for your own animals and prices.</p>
<div class="sample"><div class="card"><ul class="timeline">@foreach(array_slice($p['times'], 0, 3) as [$time, $job])<li><b>{{ $time }}</b><span>{{ $job }}</span></li>@endforeach</ul></div>
<div class="tiles"><div class="card stat"><span>Feed a day</span><b>{{ round(collect($hens['feeds'])->sum('daily'), 1) }} kg</b></div><div class="card stat"><span>Water a day</span><b>{{ round($hens['water_daily']) }} litres</b></div><div class="card stat"><span>Cost for {{ $p['days'] }} days</span><b>${{ number_format($p['cost'], 2) }}</b></div><div class="card stat shut">{{ icon('lock', 22) }}<span>The feed for each age, home mixes, safety rules and reminders are inside.</span></div></div></div>
