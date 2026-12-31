@php($r = \App\Support\Tools::run('sell-or-wait', []))
<h2>Sell now or wait?</h2><p class="muted">Worked example: 500 broilers at 2 kg.</p>
<div class="sample even"><div class="card"><table>@foreach($r as $x)<tr><td>{{ $x['label'] }}</td><td class="num"><strong>{{ $x['value'] }}</strong></td></tr>@endforeach</table></div>
<div class="card"><h3>All {{ count(\App\Support\Tools::all()) }} calculators</h3><p class="pills">@foreach(\App\Support\Tools::all() as $t)<span>{{ $t['name'] }}</span>@endforeach</p><p class="shutline">{{ icon('lock', 18) }} Sign up to use them with your own numbers.</p></div></div>
