@extends('layouts.admin')
@section('title', $direction === 'sale' ? 'Sales' : 'Purchases')
@section('actions')<a class="btn" href="/admin/finance/invoices/{{ $direction }}/new">New {{ $direction }}</a>@endsection
@section('body')
<div class="card"><div class="row" style="margin-bottom:12px">@foreach(['' => 'All', 'draft' => 'Drafts', 'posted' => 'Unpaid', 'paid' => 'Paid', 'void' => 'Void'] as $k => $t)<a class="btn sm {{ request('status', '') === $k ? '' : 'alt' }}" href="?status={{ $k }}">{{ $t }}</a>@endforeach</div>
<div class="scroll"><table><tr><th>Number</th><th>Date</th><th>{{ $direction === 'sale' ? 'Customer' : 'Supplier' }}</th><th>Status</th><th class="num">Total</th><th class="num">Unpaid</th></tr>@forelse($invoices as $i)<tr><td><a href="/admin/finance/invoice/{{ $i->id }}">{{ $i->number }}</a></td><td>{{ $i->date->format('j M Y') }}</td><td>{{ $i->contact->name }}</td><td>{{ ucfirst($i->status) }}</td><td class="num">{{ $i->currency }} {{ number_format($i->total, 2) }}</td><td class="num">{{ $i->status === 'posted' ? number_format($i->total - $i->paid, 2) : '-' }}</td></tr>@empty<tr><td colspan="6" class="empty">None yet.</td></tr>@endforelse</table></div>
<div class="row" style="margin-top:12px">@if($invoices->previousPageUrl())<a href="{{ $invoices->previousPageUrl() }}">Previous</a>@endif @if($invoices->nextPageUrl())<a href="{{ $invoices->nextPageUrl() }}">Next</a>@endif</div></div>
@endsection
