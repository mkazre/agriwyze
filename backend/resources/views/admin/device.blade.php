@extends('layouts.admin')
@section('title', $device->name)
@section('actions')<a class="btn" href="/admin/m/alert-rules/new?device_id={{ $device->id }}">Add an alert</a>@endsection
@section('body')
@if($series->keys()->intersect(config('devices.indicative'))->isNotEmpty())<div class="note warn">Nitrogen, phosphorus and potassium from this kind of probe are estimated from conductivity. Use them to spot change, never to set fertiliser rates. Send a soil sample to a laboratory for that.</div>@endif
<div class="grid g2">@forelse($series as $metric => $rows)<div class="card">@include('parts.line', ['label' => trim(config("devices.metrics.{$metric}.0").' '.config("devices.metrics.{$metric}.1")), 'points' => $rows->map(fn ($r) => ['x' => $r->recorded_at->format('j M H:i'), 'y' => $r->value])->values()->all()])</div>@empty<div class="card empty">No readings yet.</div>@endforelse</div>
@endsection
