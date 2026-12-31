@php($p = app(\App\Services\Build\Builder::class)->make('goats', ['heads' => 40]))
<h2>A house for forty goats</h2><p class="muted">Drawn and costed from one number. Yours follows what you type.</p>
<div class="sample even"><div class="card drawing" role="img" aria-label="Scale drawing of a goat house for 40 goats">{!! $p['drawings'][0]['svg'] !!}</div>
<div class="card"><h3>Materials, example prices</h3><ul class="list">@foreach(array_slice($p['bom'], 0, 3) as $b)<li><span>{{ $b['item'] }}</span><strong>{{ rtrim(rtrim(number_format($b['qty'], 1), '0'), '.') }} {{ $b['unit'] }}</strong></li>@endforeach</ul><p class="shutline">{{ icon('lock', 18) }} {{ count($p['bom']) - 3 }} more materials, the full cost and {{ count($p['steps']) }} building steps are inside.</p></div></div>
