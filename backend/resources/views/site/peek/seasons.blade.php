@php($m = \App\Services\Season::month(today()->month))
<h2>This month: {{ $m['title'] }}</h2><p class="muted">{{ $m['name'] }}. {{ $m['weather'] }}</p>
<div class="year" aria-label="The months of the year">@foreach(range(1, 12) as $n)<span @class(['now' => $n === $m['month']])>{{ \Illuminate\Support\Carbon::create(2026, $n)->format('M') }}</span>@endforeach</div>
<div class="sample even"><div class="card"><h3>{{ $m['jobs'][0]['title'] }}</h3><p class="small muted">{{ is_array($m['jobs'][0]['for']) ? implode(', ', $m['jobs'][0]['for']) : $m['jobs'][0]['for'] }}</p><p>{{ $m['jobs'][0]['why'] }}</p></div>
<div class="card shut">{{ icon('lock', 26) }}<h3>{{ count($m['jobs']) - 1 }} more jobs in {{ $m['title'] }}</h3><p>Sign up to see the ones for your own crops and animals, and to put them on your job list.</p></div></div>
