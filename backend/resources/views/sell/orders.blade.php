@extends('layouts.admin')
@section('title', 'Market orders')
@section('body')
<nav class="chips" style="margin-bottom:14px">@foreach(['new' => 'To answer', 'open' => 'To hand over', 'old' => 'Finished'] as $k => $n)<a href="/admin/market/orders?show={{ $k }}" @if($tab === $k) aria-current="page" @endif>{{ $n }} ({{ $counts[$k] }})</a>@endforeach</nav>
@if($list->isEmpty())<div class="card empty">Nothing here.</div>@else<div class="card"><ul class="list">@foreach($list as $o)<li><span><a href="/admin/market/orders/{{ $o->id }}"><strong>{{ units($o->quantity, $o->listing->unit) }}: {{ $o->listing->title }}</strong></a><br><span class="small muted">{{ $o->name }}, {{ money($o->total()) }}{{ $o->wanted_on ? ', for '.$o->wanted_on->format('j M') : '' }}</span></span><span class="tag {{ $o->status === 'asked' && $o->turn === 'farm' ? 'critical' : $o->tone() }}">{{ $o->status === 'asked' && $o->turn === 'farm' ? 'Your answer' : $o::STATUS[$o->status] }}</span></li>@endforeach</ul></div>{{ $list->links('parts.pages') }}@endif
@endsection
