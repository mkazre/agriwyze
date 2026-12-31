@extends('layouts.admin')
@section('title', 'Website messages')
@section('body')
<div class="stack"><p class="muted">What visitors wrote on the Contact us page. Answer by phone or email, then mark it as answered.</p>
@forelse($messages as $m)<div class="card"><div class="row between"><h2>{{ $m->name }}</h2><span class="tag {{ $m->done_at ? 'good' : 'warning' }}">{{ $m->done_at ? 'Answered' : 'Waiting' }}</span></div>
<p class="muted small">{{ $m->contact }} · {{ $m->created_at->format('j M Y, H:i') }}{{ $m->farming ? ' · '.$m->farming : '' }}</p>@if($m->message)<pre>{{ $m->message }}</pre>@endif
<form method="post" action="/platform/messages/{{ $m->id }}" class="row" style="margin-top:12px">@csrf @if(filter_var($m->contact, FILTER_VALIDATE_EMAIL))<a class="btn sm" href="mailto:{{ $m->contact }}">Write an email</a>@endif<button class="btn sm alt">{{ $m->done_at ? 'Mark as waiting' : 'Mark as answered' }}</button></form></div>
@empty<div class="card empty">No messages yet.</div>@endforelse
{{ $messages->links('parts.pages') }}</div>
@endsection
