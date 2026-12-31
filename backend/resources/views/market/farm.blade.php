@extends('layouts.buyer')
@section('title', $farm->name)
@section('body')
<div class="stack"><div class="card"><div class="row"><span class="ic big">{{ icon('home', 32) }}</span><div><strong>{{ $farm->region }}</strong><div class="row">@if($name['stars'])@include('parts.stars', ['n' => $name['stars']])<span class="small muted">{{ $name['n'] }} {{ Str::plural('rating', $name['n']) }}</span>@else<span class="tag">No ratings yet</span>@endif<span class="small muted">{{ $name['sold'] }} {{ Str::plural('order', $name['sold']) }} finished here</span></div></div></div>@if($farm->market['about'] ?? null)<pre style="margin-top:14px">{{ $farm->market['about'] }}</pre>@endif</div>
@if($list->isNotEmpty())<h2>For sale</h2><div class="grid g4 products">@foreach($list as $l)@include('parts.listing')@endforeach</div>{{ $list->links('parts.pages') }}@else<div class="card empty">Nothing for sale today.</div>@endif
@if($reviews->isNotEmpty())<div class="card"><h2>What buyers say</h2>@include('parts.reviews')</div>@endif</div>
@endsection
