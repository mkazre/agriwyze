@extends('layouts.admin')
@section('title', $p->name)
@section('actions')<a class="btn alt" href="/admin/store/cart">{{ icon('cart', 18) }} Basket</a>@endsection
@section('body')
<div class="cols"><div class="card"><div class="product"><div class="pic" style="height:260px">@if($p->image)<img src="/store/photo/{{ $p->id }}" alt="{{ $p->name }}">@else{{ icon($p->icon(), 80) }}@endif</div></div><p style="white-space:pre-line">{{ $p->description }}</p>
@if($p->active_ingredient)<p><strong>Active ingredient:</strong> {{ $p->active_ingredient }}</p>@endif
@if($p->withdrawal_days || $p->milk_egg_withdrawal_days)<p class="note warn">Wait {{ $p->withdrawal_days }} days before meat or harvest, and {{ $p->milk_egg_withdrawal_days }} days for milk and eggs. {{ help('Withdrawal period of '.$p->name) }}</p>@endif</div>
<div class="card">@php($t = fn ($n) => \App\Services\Store::withTax($n, $p->tax_rate))<p class="muted">{{ $p->brand }} {{ $p->pack() }}</p><p class="plan"><span class="price">{{ money($t($price)) }}</span></p>@if($price < $p->price)<p class="small">Usual price {{ money($t($p->price)) }}. You save {{ money($t($p->price) - $t($price)) }}.</p>@endif
@if($p->supplier && $p->fulfilment === 'supplier')<p class="small muted">Sent to you by {{ $p->supplier->name }}{{ $p->supplier->isPartner() ? ', a paid partner' : '' }}.</p>@endif
@if($p->prescription)<p class="note warn">You need a vet's prescription. Add a photo of it when you order.</p>@endif
@if($left === 0)<p class="tag critical">Out of stock</p>@else<form method="post" action="/admin/store/cart" class="fields">@csrf<input type="hidden" name="product" value="{{ $p->id }}"><label>How many?<input type="number" name="quantity" min="1" @if($left) max="{{ $left }}" @endif value="1" required></label><button class="btn">{{ icon('cart', 18) }} Add to basket</button></form>@if($left && $left < 10)<p class="small">{{ $left }} left.</p>@endif @endif</div></div>
@endsection
