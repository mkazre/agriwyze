@extends('layouts.site')
@section('title', $cycle->name.' passport')
@section('body')
<main class="wrap stack" style="padding-bottom:50px"><h1 style="margin-top:20px">{{ $def['icon'] ?? '' }} {{ $cycle->name }}</h1><p class="muted">{{ $def['name'] ?? '' }}{{ $cycle->breed_variety ? ', '.$cycle->breed_variety : '' }} from {{ $farm->name }}{{ $farm->region ? ', '.$farm->region : '' }}</p>
@if($clearFrom)<div class="note warn"><strong>Not yet clear for sale.</strong> A withdrawal period runs until {{ $clearFrom->format('j M Y') }}.</div>@else<div class="note">No withdrawal period is open in the farm's records today.</div>@endif
<div class="grid g4"><div class="card stat"><span>Started</span><b>{{ $cycle->started_on->format('j M Y') }}</b></div><div class="card stat"><span>Daily records kept</span><b>{{ $records }}</b></div><div class="card stat"><span>Harvested</span><b>{{ number_format($harvests->sum('quantity_kg')) }} kg</b></div></div>
<div class="card"><h2>Medicines, vaccines and sprays</h2><div class="scroll"><table><tr><th>Date</th><th>Type</th><th>Product</th><th>Clear from</th></tr>@forelse($treatments as $t)<tr><td>{{ $t->date->format('j M Y') }}</td><td>{{ ucfirst($t->kind) }}</td><td>{{ $t->product }}</td><td>{{ $t->date->copy()->addDays(max($t->withdrawal_days, $t->milk_egg_withdrawal_days))->format('j M Y') }}</td></tr>@empty<tr><td colspan="4" class="muted">None recorded for the group.</td></tr>@endforelse</table></div></div>
<p class="small muted">This page shows records entered by the farm. {{ config('farm.brand') }} has not inspected the farm. Code {{ $cycle->passport_code }}.</p></main>
@endsection
