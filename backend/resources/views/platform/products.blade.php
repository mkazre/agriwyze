@extends('layouts.admin')
@section('title', 'Products')
@section('actions')<a class="btn" href="/platform/products/new">{{ icon('plus', 18) }} New product</a>@endsection
@section('body')
<div class="stack"><form method="get" class="row"><label class="grow"><span class="sr">Search</span><input type="search" name="q" value="{{ request('q') }}" placeholder="Name or code"></label><button class="btn">Find</button></form>
<div class="card"><table class="stacks"><thead><tr><th>Product</th><th>Sold by</th><th class="num">Price</th><th class="num">Can sell</th><th></th></tr></thead><tbody>@forelse($products as $p)@php($left = $p->available())<tr><td><a href="/platform/products/{{ $p->id }}"><strong>{{ $p->name }}</strong></a><br><span class="small muted">{{ $p->sku }}, {{ $p->pack() }}, {{ \App\Models\Product::CATEGORIES[$p->category] }}</span></td><td data-label="Sold by">{{ $p->fulfilment === 'own' ? ($p->white_label ? 'Us, own brand' : 'Us') : $p->supplier?->name }}</td><td class="num" data-label="Price">{{ money($p->price) }}</td><td class="num" data-label="Can sell">{{ $left ?? 'Any' }}</td><td><span class="tag {{ $p->active ? 'good' : '' }}">{{ $p->active ? 'On sale' : 'Off' }}</span></td></tr>@empty<tr><td class="muted">No products yet.</td></tr>@endforelse</tbody></table>{{ $products->links('parts.pages') }}</div></div>
@endsection
