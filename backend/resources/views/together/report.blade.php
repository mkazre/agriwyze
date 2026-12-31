@extends('layouts.admin')
@section('title', $r->kind === 'loan' ? 'Loan report' : 'Insurance report')
@section('actions')<button class="btn alt" onclick="print()">Print or save as PDF</button>@endsection
@section('body')
<div class="stack">@if(! $r->stopped_at && ! $r->until->isPast())<div class="card"><h2>Share it</h2><p>Whoever has this address can read the report until {{ $r->until->format('j F Y') }}. Give it only to the bank or insurer.</p><p><code>{{ \App\Support\Instance::central('/r/'.$r->code) }}</code></p><form method="post" action="/admin/farm-report/{{ $r->id }}/stop" data-confirm="Stop this link?">@csrf<button class="btn sm alt">Stop the link</button></form></div>@endif
@include('parts.farm-report')</div>
@endsection
