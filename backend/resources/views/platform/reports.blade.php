@extends('layouts.admin')
@section('title', 'Reported posts')
@section('body')
<div class="stack">@forelse($rows as $r)<div class="card"><span class="tag warning">{{ $r->n }} {{ $r->n == 1 ? 'report' : 'reports' }}: {{ implode(', ', array_unique(explode(',', $r->reasons))) }}</span>@if($r->item->hidden_at) <span class="tag">Hidden now</span>@endif<p class="small muted">{{ $r->item->user->name }}, {{ $r->item->community->name ?? $r->item->post?->community?->name }}, {{ $r->item->created_at->format('j M Y') }}</p><pre>{{ $r->item->body }}</pre><div class="row" style="margin-top:10px"><form method="post" action="/platform/reports/{{ $r->target }}/{{ $r->target_id }}/hide">@csrf<button class="btn sm red">Hide it</button></form><form method="post" action="/platform/reports/{{ $r->target }}/{{ $r->target_id }}/restore">@csrf<button class="btn sm alt">It is fine</button></form></div></div>@empty<div class="card empty">No reports. All is well.</div>@endforelse</div>
@endsection
