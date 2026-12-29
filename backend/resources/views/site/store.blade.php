@extends('layouts.site')
@section('title', 'Farm store')
@section('body')
@php($store = app(\App\Services\Store::class))
<section class="band"><div class="wrap stack"><h1>Farm store</h1><p class="muted">Feed, medicine, seed and equipment. Members pay less, and deliveries go straight into their stock and accounts.</p>@include('parts.store-filter')
@if($products->isEmpty())<div class="card empty">Nothing here yet.</div>@else<div class="grid g4 products">@foreach($products as $p)@include('parts.product', ['link' => auth()->check() ? "/admin/store/p/{$p->id}" : '/login'])@endforeach</div>{{ $products->links('parts.pages') }}@endif<p class="small muted">Prices include tax. "Paid partner" means the supplier pays us to be shown first. <a href="/register">Create a farm</a> or <a href="/login">sign in</a> to order.</p></div></section>
@endsection
