@extends('layouts.admin')
@section('title', 'Cash forecast')
@section('body')
<div class="stack">@if($cliff)<div class="note bad" style="margin:0"><strong>Cash runs out on {{ \Illuminate\Support\Carbon::parse($cliff)->format('j F') }}.</strong> Sell earlier, ask buyers to pay sooner, or move a cost to later. {{ help('Cash forecast: cash runs out on '.$cliff) }}</div>@endif
<div class="grid g4"><div class="card stat"><span>Cash now</span><b>{{ money($cash) }}</b></div><div class="card stat"><span>Lowest point</span><b>{{ money($low['amount']) }}</b><small>{{ \Illuminate\Support\Carbon::parse($low['date'])->format('j F') }}</small></div><div class="card stat"><span>In 90 days</span><b>{{ money($end) }}</b></div></div>
<div class="card">@include('parts.line', ['label' => 'Expected cash ($)', 'points' => $points])</div>
<div class="card"><h2>What we counted</h2><p class="small muted">Unpaid invoices and bills, repeating invoices, wages, and your usual small costs of {{ money($habit) }} a week. Sales you have not invoiced are not in here. Late invoices are expected in two weeks.</p><div class="scroll"><table><tr><th>Date</th><th>What</th><th class="num">In or out</th></tr>@forelse($flows as $f)<tr><td class="nowrap">{{ \Illuminate\Support\Carbon::parse($f['date'])->format('j M') }}</td><td>{{ $f['what'] }}@if($f['kind'] === 'estimate') <span class="tag">Estimate</span>@endif</td><td class="num">{{ money($f['amount']) }}</td></tr>@empty<tr><td class="muted">Nothing expected yet.</td></tr>@endforelse</table></div></div></div>
@endsection
