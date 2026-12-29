@extends('layouts.admin')
@section('title', 'My orders')
@section('actions')<a class="btn" href="/admin/store">Open the store</a>@endsection
@section('body')
<div class="card"><table class="stacks"><thead><tr><th>Order</th><th>Date</th><th>Status</th><th class="num">Total</th></tr></thead><tbody>@forelse($orders as $o)<tr><td><a href="/admin/store/orders/{{ $o->number }}"><strong>{{ $o->number }}</strong></a><br><span class="small muted">{{ $o->lines->pluck('name')->join('; ') }}</span></td><td data-label="Date">{{ $o->created_at->format('j M Y') }}</td><td data-label="Status"><span class="tag {{ ['placed' => 'warning', 'delivered' => 'good', 'cancelled' => 'critical'][$o->status] ?? '' }}">{{ \App\Models\Order::STATUS[$o->status] }}</span></td><td class="num" data-label="Total">{{ money($o->total) }}</td></tr>@empty<tr><td class="muted">No orders yet.</td></tr>@endforelse</tbody></table>{{ $orders->links('parts.pages') }}</div>
@endsection
