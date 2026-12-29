@extends('layouts.admin')
@section('title', $plan ? 'Feeding: '.lcfirst($plan['animal']) : 'Feeding guides')
@section('body')
<div class="stack">
@if(! $plan)
<p class="muted">What to feed, how much and when. Choose your animal.</p>
<div class="grid g3">@foreach($choices as $k => $d)<a class="card tile" href="/admin/feeding/{{ $k }}"><span class="ic">{{ icon($d['icon'], 24) }}</span><strong>{{ $d['name'] }}</strong></a>@endforeach</div>
@else
<div class="card">@include('parts.feed-form')</div>
@if($running->isNotEmpty() && app(\App\Support\CurrentFarm::class)->allows('production'))<div class="card"><h2>Follow this plan</h2><form method="post" action="/admin/feeding/{{ $type }}" class="fields">@csrf
<input type="hidden" name="season" value="{{ $plan['season'] }}"><input type="hidden" name="milk" value="{{ $plan['milk'] }}"><input type="hidden" name="fish_g" value="{{ $plan['fish_g'] }}"><input type="hidden" name="heads" value="{{ $plan['heads'] }}">@unless($plan['phases'])@foreach($plan['groups'] as $k => $g)<input type="hidden" name="stage[{{ $k }}]" value="{{ $g['count'] }}">@endforeach @endunless
@foreach($plan['buy'] as $k => $b)<input type="hidden" name="price[{{ $k }}]" value="{{ $b['price'] }}">@endforeach
<label>For<select name="cycle">@foreach($running as $c)<option value="{{ $c->id }}" @selected($cycle?->id === $c->id)>{{ $c->name }}</option>@endforeach</select></label><div><button class="btn">Save and remind me at feeding times</button></div></form></div>@endif
@include('parts.feed-plan', ['signed' => true])
@endif
</div>
@endsection
