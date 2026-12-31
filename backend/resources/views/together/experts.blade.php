@extends('layouts.admin')
@section('title', 'Vets and agronomists')
@section('body')
<div class="stack"><div class="note warn">If an animal is dying, or a person is ill, do not wait for a booking. Phone your vet or the clinic now.</div>
@if($mine->isNotEmpty())<div class="card"><h2>Your bookings</h2><ul class="list">@foreach($mine as $b)<li><span><a href="/admin/bookings/{{ $b->id }}"><strong>{{ $b->expert->name }}</strong></a><br><span class="small muted">{{ $b->way === 'visit' ? 'Visit' : 'Call' }}, {{ $b->at->format('j M Y, H:i') }}</span></span><span class="tag {{ ['agreed' => 'good', 'asked' => 'warning', 'declined' => 'critical'][$b->status] ?? '' }}">{{ $b::STATUS[$b->status] }}</span></li>@endforeach</ul></div>@endif
<nav class="chips"><a href="/admin/experts" @if(! $kind) aria-current="page" @endif>All</a>@foreach(\App\Models\Expert::KINDS as $k => $n)<a href="/admin/experts?kind={{ $k }}" @if($kind === $k) aria-current="page" @endif>{{ $n }}</a>@endforeach</nav>
@if($list->isEmpty())<div class="card empty">No expert covers your area yet. Ask our team with a help ticket, and we look for one.</div>@endif
<div class="grid g2">@foreach($list as $e)@php([$stars, $n] = $e->score())<div class="card"><h2><a href="/admin/experts/{{ $e->id }}">{{ $e->name }}</a></h2><p class="small muted">{{ $e::KINDS[$e->kind] }}, {{ $e->place }}{{ $e->far ? ", about {$e->far} km" : '' }}{{ $stars ? ". $stars of 5 from $n ".Str::plural('farm', $n) : '' }}</p><p>{{ Str::limit($e->about, 160) }}</p><p>@if($e->visit_price !== null && ($e->far === null || $e->far <= $e->km))Visit {{ money($e->visit_price) }}. @endif @if($e->call_price !== null)Call {{ money($e->call_price) }}.@endif</p><a class="btn sm" href="/admin/experts/{{ $e->id }}">Look and book</a></div>@endforeach</div>
<p class="small muted">Are you a vet or agronomist? <a href="/buyer/expert">Offer your work here</a>.</p></div>
@endsection
