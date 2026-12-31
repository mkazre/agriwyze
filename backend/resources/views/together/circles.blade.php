@extends('layouts.admin')
@section('title', 'Savings groups and co-ops')
@section('body')
<div class="cols"><div class="stack"><div class="card"><h2>Your groups</h2>@if($list->isEmpty())<p class="empty">You are in no group yet.</p>@else<ul class="list">@foreach($list as $p)<li><span>@if($p->state === 'in')<a href="/admin/groups/{{ $p->circle_id }}"><strong>{{ $p->circle->name }}</strong></a>@else<strong>{{ $p->circle->name }}</strong>@endif<br><span class="small muted">{{ $p->circle->kind === 'savings' ? 'Savings group' : 'Co-op' }}, {{ strtolower($p::ROLES[$p->role]) }}</span></span>@if($p->state === 'asked')<span class="tag warning">Waiting</span>@elseif($p->circle->closed_at)<span class="tag">Closed</span>@endif</li>@endforeach</ul>@endif</div>
<div class="card"><h2>Join a group</h2><form method="post" action="/admin/groups/join" class="fields">@csrf<label>Code from an officer<input name="code" required maxlength="12" value="{{ old('code') }}"></label><button class="btn alt">Ask to join</button></form></div></div>
<div class="card"><h2>Start a group</h2>@include('together.circle-form', ['c' => null, 'to' => '/admin/groups'])</div></div>
@endsection
