{{-- $points: [['x' => label, 'y' => number]], $label --}}
@php($n = count($points))
@if($n < 2)<p class="muted small">The {{ strtolower($label) }} chart appears after two readings.</p>
@else
@php($ys = array_column($points, 'y')) @php($hi = max($ys)) @php($lo = min(0, min($ys))) @php($range = ($hi - $lo) ?: 1)
@php($px = fn ($i) => 46 + $i * 580 / ($n - 1)) @php($py = fn ($v) => 150 - ($v - $lo) / $range * 130)
<div class="chart"><h3>{{ $label }}</h3>
<svg viewBox="0 0 640 178" role="img" aria-label="{{ $label }}, from {{ $points[0]['x'] }} to {{ $points[$n - 1]['x'] }}">
@foreach([$lo, ($lo + $hi) / 2, $hi] as $g)<line x1="46" x2="626" y1="{{ $py($g) }}" y2="{{ $py($g) }}" stroke="#e2e8e4"/><text x="40" y="{{ $py($g) + 4 }}" text-anchor="end" font-size="11" fill="#4e5d55">{{ rtrim(rtrim(number_format($g, 1), '0'), '.') }}</text>@endforeach
<polyline class="trace" fill="none" stroke="#0b6b45" stroke-width="3" stroke-linejoin="round" points="@foreach($points as $i => $p){{ round($px($i), 1) }},{{ round($py($p['y']), 1) }} @endforeach"/>
<circle cx="{{ $px($n - 1) }}" cy="{{ $py($points[$n - 1]['y']) }}" r="4" fill="#0b6b45" stroke="#fff" stroke-width="2"/>
<text x="46" y="172" font-size="11" fill="#4e5d55">{{ $points[0]['x'] }}</text><text x="626" y="172" text-anchor="end" font-size="11" fill="#4e5d55">{{ $points[$n - 1]['x'] }}</text>
@foreach($points as $i => $p)<rect x="{{ $px($i) - 290 / ($n - 1) }}" y="0" width="{{ 580 / ($n - 1) }}" height="155" fill="transparent" data-tip="{{ $p['x'] }}: {{ round($p['y'], 2) }}" data-y="{{ $py($p['y']) }}"/>@endforeach
</svg><div class="tip"></div>
<details><summary>Show as table</summary><div class="scroll"><table><tr><th>Date</th><th class="num">{{ $label }}</th></tr>@foreach(array_slice(array_reverse($points), 0, 60) as $p)<tr><td>{{ $p['x'] }}</td><td class="num">{{ round($p['y'], 2) }}</td></tr>@endforeach</table></div></details>
</div>
@endif
