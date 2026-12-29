@extends('layouts.admin')
@section('title', $def['name'])
@section('body')
<div class="stack">
<div class="grid g2">
<div class="card"><h2>Start a new {{ $def['engine'] === 'crop' ? 'planting' : (in_array($def['engine'], ['herd', 'dairy', 'bees']) ? 'group' : 'batch') }}</h2>
<form method="post" action="/admin/cycles" class="fields">@csrf<input type="hidden" name="enterprise" value="{{ $type }}">
<label>Name<input name="name" required value="{{ old('name', $def['name'].' '.now()->format('M Y')) }}"></label><label>Start date<input type="date" name="started_on" required value="{{ old('started_on', today()->toDateString()) }}"></label>
@if($def['engine'] === 'crop')<label>Hectares<input type="number" step="any" min="0" name="hectares" required value="{{ old('hectares') }}"></label>@else<label>Number of {{ $def['unit'] }}<input type="number" min="0" name="quantity" required value="{{ old('quantity') }}"></label>@endif
<label>{{ $def['engine'] === 'crop' ? 'Variety' : 'Breed' }}<input name="breed_variety" value="{{ old('breed_variety') }}"></label><label>Place<select name="plot_id">@include('parts.options', ['rows' => $plots])</select></label><label>Target price ($)<input type="number" step="any" min="0" name="target_price" value="{{ old('target_price') }}"></label>
<div class="wide"><button class="btn">Start and build my calendar</button></div></form></div>
<div class="card"><h2>What you get</h2><ul class="list"><li>{{ count($def['tasks']) }} dated tasks from preparation to sale</li><li>Daily records made for {{ strtolower($def['name']) }}</li><li>Costs, break-even price and margin from your real accounts</li>@if($animals !== null)<li><span>{{ $animals }} tagged animals</span><a href="/admin/m/animals">Open the register</a></li>@endif @if(app(\App\Support\CurrentFarm::class)->allows('doctor'))<li><a href="/admin/doctor">Doctor for {{ strtolower($def['name']) }}</a></li>@endif</ul></div>
</div>
<div class="card"><h2>Compare your cycles</h2>
@if($cycles->isEmpty())<p class="empty">Your cycles will appear side by side here, so you can see which one made more money and why.</p>
@else @php($keys = $compare->flatMap(fn ($x) => array_keys($x[1]['kpis']))->unique()->reject(fn ($k) => in_array($k, ['income', 'cost', 'margin', 'unit_cost', 'cost_head', 'cost_ha', 'cost_day', 'cost_tray']) && ! app(\App\Support\CurrentFarm::class)->allows('finance')))
<div class="scroll"><table><tr><th>Cycle</th><th>Status</th>@foreach($keys as $k)<th class="num">{{ $compare->map(fn ($x) => $x[1]['kpis'][$k]['label'] ?? null)->filter()->first() }}</th>@endforeach</tr>@foreach($compare as [$c, $m])<tr><td><a href="/admin/cycles/{{ $c->id }}">{{ $c->name }}</a></td><td>{{ $c->status }}</td>@foreach($keys as $k)<td class="num">{{ isset($m['kpis'][$k]) ? kpi($m['kpis'][$k]) : '-' }}</td>@endforeach</tr>@endforeach</table></div>@endif</div>
</div>
@endsection
