@extends('layouts.admin')
@section('title', 'Reconcile')
@section('body')
<div class="row" style="margin-bottom:14px">@foreach($cash as $a)<a class="btn sm {{ $a->id === $account->id ? '' : 'alt' }}" href="?account={{ $a->id }}">{{ $a->name }}</a>@endforeach</div>
<form method="post" action="?account={{ $account->id }}" class="card">@csrf<div class="fields"><label>Statement date<input type="date" name="statement_date" required value="{{ old('statement_date', today()->toDateString()) }}"></label><label>Statement balance<input type="number" step="0.01" name="statement_balance" required value="{{ old('statement_balance') }}"></label><button class="btn">Reconcile ticked lines</button></div>
<div class="scroll" style="margin-top:12px"><table><tr><th>On statement</th><th>Date</th><th>Details</th><th class="num">In</th><th class="num">Out</th></tr>@forelse($open as $l)<tr><td><input type="checkbox" name="lines[]" value="{{ $l->id }}" aria-label="Entry {{ $l->entry->number }}" @checked(in_array($l->id, old('lines', [])))></td><td>{{ $l->entry->date->format('j M Y') }}</td><td>{{ $l->entry->memo }}</td><td class="num">{{ $l->debit > 0 ? number_format($l->debit, 2) : '' }}</td><td class="num">{{ $l->credit > 0 ? number_format($l->credit, 2) : '' }}</td></tr>@empty<tr><td colspan="5" class="empty">Everything is reconciled.</td></tr>@endforelse</table></div></form>
@endsection
