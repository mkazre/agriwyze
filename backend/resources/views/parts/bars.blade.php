{{-- $months: label, income, cost --}}
@php($hi = max(1, $months->max('income'), $months->max('cost'))) @php($slot = 580 / $months->count()) @php($w = min(24, $slot / 2 - 6))
<div class="chart">
<div class="legend"><span><i style="background:var(--s1)"></i>Income</span><span><i style="background:var(--s2)"></i>Cost</span></div>
<svg viewBox="0 0 640 178" role="img" aria-label="Income and cost by month">
@foreach([0, .5, 1] as $g)<line x1="46" x2="626" y1="{{ 150 - $g * 130 }}" y2="{{ 150 - $g * 130 }}" stroke="#dbe2d9"/><text x="40" y="{{ 154 - $g * 130 }}" text-anchor="end" font-size="11" fill="#55635a">{{ number_format($hi * $g) }}</text>@endforeach
@foreach($months as $i => $m)
@foreach([['income', -$w - 1, '#257de0'], ['cost', 1, '#f47230']] as [$k, $dx, $fill])
@php($h = max(0, $m[$k]) / $hi * 130) @php($x = 46 + $slot * ($i + .5) + $dx) @php($r = min(4, $h))
<path d="M{{ $x }},150 v{{ -($h - $r) }} q0,{{ -$r }} {{ $r }},{{ -$r }} h{{ $w - 2 * $r }} q{{ $r }},0 {{ $r }},{{ $r }} v{{ $h - $r }} z" fill="{{ $fill }}"/>
<rect x="{{ $x - 1 }}" y="10" width="{{ $w + 2 }}" height="142" fill="transparent" data-tip="{{ $m['label'] }} {{ $k }}: {{ money($m[$k]) }}" data-y="{{ 150 - $h }}"/>
@endforeach
<text x="{{ 46 + $slot * ($i + .5) }}" y="170" text-anchor="middle" font-size="11" fill="#55635a">{{ $m['label'] }}</text>
@endforeach
</svg><div class="tip"></div>
<details><summary>Show as table</summary><table><tr><th>Month</th><th class="num">Income</th><th class="num">Cost</th></tr>@foreach($months as $m)<tr><td>{{ $m['label'] }}</td><td class="num">{{ money($m['income']) }}</td><td class="num">{{ money($m['cost']) }}</td></tr>@endforeach</table></details>
</div>
