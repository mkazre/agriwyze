{{-- The weather widget. $sky: Weather, $advice: Advice, $big: on its own page --}}
@php($f = $sky->forecast()) @php($board = $advice->board()) @php($big ??= false)
@if($f)
@php($now = $f->hours[0]) @php($today = $f->days[0]) @php($lo = min(array_column($f->days, 'min'))) @php($hi = max(array_column($f->days, 'max'))) @php($per = 100 / max(1, $hi - $lo)) @php($wet = max(10, max(array_column($f->days, 'rain'))))
@php($spray = $board && app(\App\Support\Access::class)->has('weather.water') && collect($board)->contains('kind', 'crops') ? ($f->spray()[0] ?? null) : null)
<section class="card sky" aria-label="Weather">
<div class="skynow"><div class="skytemp">{{ icon($now['rain'] >= .5 ? 'rain' : ($now['cloud'] < 45 ? ($now['at']->hour >= 6 && $now['at']->hour < 18 ? 'sun' : 'moon') : 'cloud'), 52) }}<div><b>{{ round($now['temp']) }}°</b><span>{{ ucfirst($sky->place()) }} now</span></div></div>
<div class="grow"><h2>{{ $advice->headline() }}</h2><div class="skyfacts"><span>{{ icon('rain', 16) }} {{ $today['rain'] < .5 ? 'No rain' : round($today['rain'], 1).' mm' }} today</span><span>{{ icon('wind', 16) }} {{ round($now['wind']) }} km/h</span><span>{{ icon('drop', 16) }} {{ round($now['rh']) }}% damp</span>@if($spray)<span>{{ icon('check', 16) }} Spray {{ \App\Services\Weather\Advice::block($spray) }}</span>@endif</div></div>
@unless($big)<a class="btn dark" href="/admin/weather">Full weather</a>@endunless</div>
<ol class="skydays">@foreach($f->days as $i => $d)
<li><strong>{{ $i ? $d['date']->format('D') : 'Today' }}</strong><span class="small">{{ $d['date']->format('j M') }}</span>{{ icon($d['icon'], 26) }}
<span class="skybar" aria-hidden="true"><i style="bottom:{{ round(($d['min'] - $lo) * $per) }}%;top:{{ round(($hi - $d['max']) * $per) }}%"></i></span>
<span><b>{{ round($d['max']) }}°</b> <span class="lo">{{ round($d['min']) }}°</span></span>
<span class="skyrain"><i style="width:{{ round($d['rain'] / $wet * 100) }}%"></i></span><span class="small">{{ $d['rain'] < .5 ? 'Dry' : round($d['rain']).' mm' }}</span></li>@endforeach</ol>
</section>
@elseif($big || $sky->place())
<section class="card row between"><div class="row">{{ icon('cloud', 28) }}<div><h2>Weather</h2><p class="muted" style="margin:0">{{ $sky->place() ? 'We are getting the weather for '.$sky->place().'. Look again in a minute.' : 'We could not find your place on the map. Type your district or nearest town in Settings.' }}</p></div></div>@unless($sky->place())<a class="btn alt" href="/admin/settings#place">Open Settings</a>@endunless</section>
@else
<section class="card row between"><div class="row">{{ icon('rain', 28) }}<div><h2>Get weather for your farm</h2><p class="muted" style="margin:0">Tell us your district. Then we warn you about cold, heat and storms, and put the right jobs on your list.</p></div></div>@if(app(\App\Support\CurrentFarm::class)->allows('settings'))<a class="btn" href="/admin/settings">Set my district</a>@endif</section>
@endif
