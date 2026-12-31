@extends('layouts.buyer')
@section('title', 'My orders')
@section('body')
<nav class="chips" style="margin-bottom:14px"><a href="/buyer/orders" @if(! $old) aria-current="page" @endif>Open</a><a href="/buyer/orders?show=old" @if($old) aria-current="page" @endif>Finished</a></nav>
@if($list->isEmpty())<div class="card empty"><p>{{ $old ? 'Nothing finished yet.' : 'You have no open orders.' }}</p><a class="btn" href="/market">Look in the market</a></div>
@else<div class="card"><ul class="list">@foreach($list as $o)<li><span><a href="/buyer/orders/{{ $o->id }}"><strong>{{ $o->listing->title }}</strong></a><br><span class="small muted">{{ units($o->quantity, $o->listing->unit) }} from {{ $o->farm->name }}, {{ money($o->total()) }}</span></span><span class="tag {{ $o->status === 'asked' && $o->turn === 'buyer' ? 'critical' : $o->tone() }}">{{ $o->status === 'asked' && $o->turn === 'buyer' ? 'Your answer' : $o::STATUS[$o->status] }}</span></li>@endforeach</ul></div>{{ $list->links('parts.pages') }}@endif
@endsection
