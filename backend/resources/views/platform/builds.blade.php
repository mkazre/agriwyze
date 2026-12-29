@extends('layouts.admin')
@section('title', 'Build requests')
@section('body')
<div class="stack"><nav class="chips" aria-label="Status">@foreach(\App\Models\Design::STATUS as $k => $t)@continue($k === 'saved')<a href="?status={{ $k }}" @if($status === $k) aria-current="page" @endif>{{ $t }} ({{ $counts[$k] ?? 0 }})</a>@endforeach</nav>
<div class="card"><ul class="list">@forelse($list as $d)<li><div class="grow"><a href="/platform/builds/{{ $d->id }}"><strong>{{ $d->name }}</strong></a><div class="small muted">{{ $farms[$d->farm_id] ?? '' }}, {{ $d->user?->name }}, {{ $d->place }}</div></div><span class="num">{{ money($d->quote ?: $d->estimate) }}</span><span class="tag {{ $status === 'requested' && $d->requested_at->lt(now()->subDays(2)) ? 'critical' : '' }}">{{ $d->requested_at->diffForHumans() }}</span></li>@empty<li class="muted">None.</li>@endforelse</ul>{{ $list->links('parts.pages') }}</div></div>
@endsection
