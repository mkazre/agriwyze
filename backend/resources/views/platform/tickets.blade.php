@extends('layouts.admin')
@section('title', 'Help tickets')
@section('body')
<div class="stack"><nav class="chips" aria-label="Status">@foreach(['open' => 'To answer', 'answered' => 'Answered', 'closed' => 'Closed'] as $k => $t)<a href="?status={{ $k }}" @if($status === $k) aria-current="page" @endif>{{ $t }} ({{ $counts[$k] ?? 0 }})</a>@endforeach</nav><div class="card"><ul class="list">@forelse($tickets as $t)<li><div><a href="/platform/tickets/{{ $t->id }}"><strong>{{ $t->subject }}</strong></a><div class="small muted">#{{ $t->id }}, {{ $t->user->name }}, {{ $t->farm->name }}, {{ $t->farm->subscription?->package->name }}</div></div><span class="tag {{ $status === 'open' && $t->updated_at->lt(now()->subDay()) ? 'critical' : '' }}">{{ $t->updated_at->diffForHumans() }}</span></li>@empty<li class="muted">None.</li>@endforelse</ul>{{ $tickets->links('parts.pages') }}</div></div>
@endsection
