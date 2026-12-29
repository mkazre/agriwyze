@extends('layouts.admin')
@section('title', 'Farming year')
@section('body')
<div class="stack">
<div class="row" style="justify-content:space-between"><p class="muted">{{ $mine ? 'Jobs for what you are farming now.' : 'Jobs for every kind of farming.' }} @if($mine)<a href="?all=1">Show all</a>@endif</p>
@if(app(\App\Support\CurrentFarm::class)->allows('production'))<form method="post" action="/admin/season/{{ $m['month'] }}">@csrf<button class="btn">Add {{ $m['title'] }}'s jobs to my tasks</button></form>@endif</div>
@include('parts.season', ['base' => '/admin/season'])
</div>
@endsection
