@extends('layouts.admin')
@section('title', 'Suppliers')
@section('actions')<a class="btn" href="/platform/suppliers/new">{{ icon('plus', 18) }} New supplier</a>@endsection
@section('body')
<div class="card"><table class="stacks"><thead><tr><th>Supplier</th><th class="num">Products</th><th class="num">Commission</th><th>Partner</th><th class="num">You owe</th></tr></thead><tbody>@forelse($suppliers as $s)<tr><td><a href="/platform/suppliers/{{ $s->id }}"><strong>{{ $s->name }}</strong></a>@unless($s->active) <span class="tag">Off</span>@endunless</td><td class="num" data-label="Products">{{ $s->products_count }}</td><td class="num" data-label="Commission">{{ $s->commission_percent }}%</td><td data-label="Partner">{{ $s->isPartner() ? 'Until '.$s->partner_until->format('j M Y') : 'No' }}</td><td class="num" data-label="You owe">{{ money($s->owed()) }}</td></tr>@empty<tr><td class="muted">No suppliers yet.</td></tr>@endforelse</tbody></table></div>
@endsection
