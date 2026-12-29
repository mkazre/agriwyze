@php($amount = fn ($v, $u) => \App\Services\FeedPlan::amount($v, $u))
@php($open = ($farm->experience ?? 'new') === 'new' ? 'open' : '')
<div class="grid g4">
<div class="card stat"><span>{{ $plan['phases'] ? 'Feed cost for the batch' : 'Feed cost for 30 days' }}</span><b>{{ money($plan['cost']) }}</b><small>at the prices below</small></div>
<div class="card stat"><span>Cost for each {{ rtrim(config("enterprises.types.{$plan['type']}.unit"), 's') }}</span><b>{{ money($plan['cost'] / max(1, $plan['heads'])) }}</b><small>{{ $plan['days'] }} days</small></div>
@if(! $plan['phases'] && $plan['type'] !== 'fish')<div class="card stat"><span>Clean water a day</span><b>{{ number_format(array_sum(array_column($plan['groups'], 'water_daily'))) }} L</b><small>more on hot days</small></div>@endif
<div class="card stat"><span>Season</span><b>{{ $plan['season'] === 'dry' ? 'Dry' : 'Green' }}</b><small>{{ $plan['season'] === 'dry' ? 'May to October' : 'November to April' }}</small></div>
</div>
@if(($farm->purpose ?? '') === 'home')<div class="note"><strong>Spend less:</strong> {{ $plan['save'] }}</div>@endif
<div class="card"><h2>What and how much, every day</h2>
<div class="scroll"><table><tr><th>Group</th><th>Feed</th><th class="num">Each</th><th class="num">All of them, a day</th><th class="num">Water, all, a day</th></tr>
@foreach($plan['groups'] as $g)@continue($g['count'] < 1)@foreach($g['feeds'] as $i => $f)<tr>@if($i === 0)<td rowspan="{{ count($g['feeds']) }}"><strong>{{ $g['count'] }}</strong> {{ $g['name'] }}</td>@endif<td>{{ $f['name'] }}</td><td class="num">{{ $amount($f['each'], $f['unit']) }}</td><td class="num">{{ $f['grazed'] ? 'grazed' : $amount($f['daily'], $f['unit']) }}</td>@if($i === 0)<td class="num" rowspan="{{ count($g['feeds']) }}">{{ $g['water_daily'] ? number_format($g['water_daily']).' L' : '-' }}</td>@endif</tr>@endforeach @endforeach</table></div>
<p class="small muted">Grazing amounts are dry weight. Everything else is as you weigh it. These are averages: watch body condition and adjust.</p></div>
<div class="grid g2">
<div class="card"><h2>When</h2><ul class="list">@foreach($plan['times'] as [$t, $what])<li><span>{{ $what }}</span><span class="tag">{{ $t }}</span></li>@endforeach</ul></div>
<div class="card"><h2>Safety rules</h2><ul>@foreach($plan['never'] as $n)<li>{{ $n }}</li>@endforeach</ul></div>
</div>
<div class="card"><h2>Why each group eats differently</h2>@foreach($plan['groups'] as $g)<details {{ $open }}><summary>{{ $g['name'] }}</summary><p>{{ $g['why'] }}</p></details>@endforeach</div>
<div class="card"><h2>{{ $plan['phases'] ? 'Feed for the whole batch' : 'Feed to have ready for 30 days' }}</h2>
<form method="get">@foreach(request()->except(['price', '_token']) as $k => $v)@if(is_array($v))@foreach($v as $kk => $vv)<input type="hidden" name="{{ $k }}[{{ $kk }}]" value="{{ $vv }}">@endforeach @else<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif @endforeach
<div class="scroll"><table><tr><th>Feed</th><th class="num">Amount</th><th class="num">50 kg bags</th><th class="num">Your price per kg or litre ($)</th><th class="num">Cost</th></tr>
@foreach($plan['buy'] as $k => $b)@continue($b['grazed'] || $b['kg'] <= 0)<tr><td>{{ $b['name'] }}@if($b['own']) <span class="tag good">{{ $k === 'milk' ? 'From your own cows' : 'You can grow this' }}</span>@endif</td><td class="num">{{ $amount($b['kg'], $b['unit']) }}</td><td class="num">{{ $b['bags'] ?? '-' }}</td><td class="num"><input type="number" step="any" min="0" name="price[{{ $k }}]" value="{{ $b['price'] }}" aria-label="Price of {{ $b['name'] }}"></td><td class="num">{{ money($b['cost']) }}</td></tr>@endforeach</table></div>
<p class="small muted">Prices shown are examples. Type in what you pay.</p><button class="btn alt sm">Use my prices</button></form></div>
@foreach($plan['mixes'] as $mix)<div class="card"><h2>Mix your own: {{ lcfirst($mix['name']) }}</h2><div class="grid g2"><div class="scroll"><table><tr><th>Ingredient</th><th class="num">For 100 kg</th><th class="num">For 500 kg</th></tr>@foreach($mix['parts'] as $n => $kg)<tr><td>{{ $n }}</td><td class="num">{{ $kg }} kg</td><td class="num">{{ $kg * 5 }} kg</td></tr>@endforeach</table><p class="small muted">About {{ $mix['protein'] }}% protein, worked out from typical ingredients.</p></div><ol>@foreach($plan['mix_steps'] as $s)<li>{{ $s }}</li>@endforeach</ol></div></div>@endforeach
@if(($farm->purpose ?? '') !== 'home')<div class="card"><h2>Spend less</h2><p>{{ $plan['save'] }}</p></div>@endif
<div class="note warn">@if($plan['check'])Some groups use usual planning figures: {{ implode(', ', array_map('lcfirst', array_column(array_filter($plan['groups'], fn ($g) => $g['basis'] === 'typical'), 'name'))) }}. @endif Ask your livestock extension officer or vet to check this plan before a big change.@if($plan['sources']) Based on: @foreach($plan['sources'] as [$n, $u])<a href="{{ $u }}" rel="noopener">{{ $n }}</a>{{ $loop->last ? '.' : ', ' }}@endforeach @endif</div>
