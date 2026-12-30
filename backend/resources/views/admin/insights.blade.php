@extends('layouts.admin')
@section('title', 'Insights')
@section('body')
@php($list = $theme ? $all->where('theme', $theme) : $all) @php($ai = app(\App\Support\Access::class)->has('insights.ai'))
<div class="stack">
<p class="muted" style="margin:0">Your own records, compared with what good farmers reach, the time of year and your area.</p>
<nav class="chips" aria-label="Themes"><a href="/admin/insights" @if(! $theme) aria-current="true" @endif>All ({{ $all->count() }})</a>@foreach(\App\Services\Insights::THEMES as $k => [$n, $ic])@if($all->contains('theme', $k))<a href="/admin/insights?theme={{ $k }}" @if($theme === $k) aria-current="true" @endif>{{ icon($ic, 16) }} {{ $n }} ({{ $all->where('theme', $k)->count() }})</a>@endif @endforeach</nav>
<div class="cols"><div class="card"><h2>{{ $theme ? \App\Services\Insights::THEMES[$theme][0] : 'Most important first' }}</h2><ul class="list insights">@forelse($list as $x)@include('parts.insight')@empty<li class="muted">Nothing to report yet. Start a batch and save a record each day, and insights appear here.</li>@endforelse</ul></div>
<div class="stack">@include('parts.score')
@if($ai)<div class="card"><h2>{{ icon('star', 20) }} A full report by Agriwyze AI</h2><p class="muted">It reads your records and writes what is going well, what costs you money, and a plan for four weeks. This takes about a minute.</p><form method="post" action="/admin/insights" class="fields">@csrf<label class="wide">About<select name="theme"><option value="all">The whole farm</option>@foreach(\App\Services\Insights::THEMES as $k => [$n])@continue($k === 'money' && ! app(\App\Support\CurrentFarm::class)->allows('finance') || $k === 'weather' && ! app(\App\Support\Access::class)->has('weather.ai'))<option value="{{ $k }}" @selected($theme === $k)>{{ $n }}</option>@endforeach</select></label><button class="btn" data-wait="Reading your records">Write my report</button></form><p class="small muted"><a href="/admin/information">How your data is used</a></p></div>@endif
@if($reports->isNotEmpty())<div class="card"><h2>Your reports</h2><ul class="list">@foreach($reports as $r)<li><a href="/admin/insights/{{ $r->id }}">{{ $r->body['headline'] ?? 'Report' }}</a><span class="small muted">{{ $r->created_at->format('j M') }}</span></li>@endforeach</ul></div>@endif</div></div>
</div>
@endsection
