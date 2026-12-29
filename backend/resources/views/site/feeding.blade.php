@extends('layouts.site')
@section('title', $plan ? 'How to feed '.$plan['heads'].' '.lcfirst($plan['animal']) : 'Feeding guides')
@section('description', 'What to feed your animals, how much and when, with costs and home-mix recipes.')
@section('explains', '1')
@section('body')
<main class="wrap stack" style="padding-top:26px;padding-bottom:50px">
<h1>{{ $plan ? 'Feeding '.lcfirst($plan['animal']) : 'What to feed, how much and when' }}</h1>
@if(! $plan)<div class="grid g3">@foreach($choices as $k => $d)<a class="card tile" href="/feeding/{{ $k }}"><span class="ic">{{ icon($d['icon'], 24) }}</span><strong>{{ $d['name'] }}</strong></a>@endforeach</div>
@else<p><a href="/feeding">All animals</a></p><div class="card">@include('parts.feed-form')</div>@include('parts.feed-plan')
<div class="card"><h2>Get reminded at feeding times</h2><p>Create a free farm to save this plan, with reminders on your phone.</p><a class="btn" href="/register">Create my farm</a></div>@endif
</main>
@endsection
