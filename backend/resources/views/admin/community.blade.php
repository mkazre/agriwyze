@extends('layouts.admin')
@section('title', 'Community')
@section('body')
<div class="stack">
<p class="muted">Ask, share photos and learn from other farmers. They see only the name you choose here, never your farm's records or money.</p>
<div class="grid g2"><div class="card"><h2>Your name here</h2><form method="post" action="/admin/community/name" class="fields">@csrf<label>Shown to other farmers<input name="community_name" required minlength="2" maxlength="40" value="{{ $name }}"></label><div><button class="btn alt">Save</button></div></form></div>
<div class="card"><h2>Start a community</h2><form method="post" action="/admin/community" class="fields">@csrf<label>Name<input name="name" required minlength="3" maxlength="60" placeholder="Apple growers of Nyanga" value="{{ old('name') }}"></label><label>About what?<select name="topic"><option value="">Something else</option>@foreach(config('enterprises.types') as $k => $d)<option value="{{ $k }}">{{ $d['name'] }}</option>@endforeach</select></label><label class="wide">What is it for?<input name="about" maxlength="500" value="{{ old('about') }}"></label><div><button class="btn">Start it</button></div></form></div></div>
@php($mine = $communities->where('joined', true))
@if($mine->isNotEmpty())<h2>Yours</h2><div class="grid g3">@foreach($mine as $c)<a class="card tile" href="/admin/community/c/{{ $c['slug'] }}"><span class="ic">{{ icon($c['icon'], 24) }}</span><span><strong>{{ $c['name'] }}</strong><br><span class="small muted">{{ $c['members'] }} {{ \Illuminate\Support\Str::plural('member', $c['members']) }}, {{ $c['posts'] }} {{ \Illuminate\Support\Str::plural('post', $c['posts']) }}</span></span></a>@endforeach</div>@endif
<h2>{{ $mine->isNotEmpty() ? 'New in your communities' : 'New posts' }}</h2>
@forelse($feed as $p)@include('parts.post')@empty<div class="card empty">Nothing here yet. Open a community below and ask the first question.</div>@endforelse
<h2>Find a community</h2><div class="grid g3">@foreach($communities->where('joined', false) as $c)<a class="card tile" href="/admin/community/c/{{ $c['slug'] }}"><span class="ic">{{ icon($c['icon'], 24) }}</span><span><strong>{{ $c['name'] }}</strong><br><span class="small muted">{{ $c['members'] }} {{ \Illuminate\Support\Str::plural('member', $c['members']) }}, {{ $c['posts'] }} {{ \Illuminate\Support\Str::plural('post', $c['posts']) }}</span></span></a>@endforeach</div>
</div>
@endsection
