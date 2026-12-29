@extends('layouts.admin')
@section('title', 'Store')
@section('actions')<a class="btn alt" href="/admin/store/orders">{{ icon('truck', 18) }} My orders</a><a class="btn" href="/admin/store/cart">{{ icon('cart', 18) }} Basket{{ $basket ? " ($basket)" : '' }}</a>@endsection
@section('body')
<div class="stack">@include('parts.store-filter')
@if($products->isEmpty())<div class="card empty">Nothing here yet. Tell us what you need and we will look for it. <a href="/admin/support?about=Store">Ask our team</a></div>@else<div class="grid g4 products">@foreach($products as $p)@include('parts.product', ['link' => "/admin/store/p/{$p->id}"])@endforeach</div>{{ $products->links('parts.pages') }}@endif
<p class="small muted">Prices include tax. "Paid partner" means the supplier pays us to be shown first.</p></div>
@endsection
