@extends('layouts.admin')
@section('title', $title)
@section('body')
<div class="stack">
<p class="lead">{{ $intro }} {{ help($title.'. '.$intro) }}</p>
@if($needs === 'pin')<div class="note warn row between"><span>Pin your farm first, so we know where to look.</span>@if($settings)<a class="btn sm" href="/admin/settings#place">Pin my farm</a>@endif</div>
@elseif($loose)<div class="note warn row between"><span>We measure from the middle of your district. Pin your farm to measure from your own land.</span>@if($settings)<a class="btn sm" href="/admin/settings#place">Pin my farm</a>@endif</div>
@elseif($needs === 'field')<div class="note warn">{{ $pin ? 'Pin a field below, and we start looking at it.' : 'No field is pinned yet. Ask the owner or manager to pin one.' }}</div>@endif
@if($spots && count($spots) > 1)<nav class="row" aria-label="Field">@foreach($spots as $s)<a class="btn sm {{ $spot['id'] === $s['id'] ? '' : 'alt' }}" @if($spot['id'] === $s['id']) aria-current="true" @endif href="/admin/{{ $part }}?plot={{ $s['id'] }}">{{ $s['name'] }}</a>@endforeach</nav>@endif
@if($choice)<form method="get" class="card row"><label class="grow">{{ $choice['label'] }}<select name="{{ $choice['name'] }}" data-go>@foreach($choice['options'] as [$v, $t])<option value="{{ $v }}" @selected($v === $choice['value'])>{{ $t }}</option>@endforeach</select></label><button class="btn alt">Show</button></form>@endif
@if($waiting)<div class="card row" data-wait-for>{{ icon('clock', 28) }}<div><h2>We are getting this for you</h2><p class="muted" style="margin:0">The first time takes a minute or two. This page looks again by itself.</p></div></div>@endif
@foreach($blocks as $b)@include('parts.live-'.$b['type'], ['b' => $b])@endforeach
@if($spots !== null && $pin)
@php($at = collect($pin['fields'])->firstWhere('id', $pin['plot']))
<details class="card" id="pin" @if(! $spots || $errors->any() || ($part === 'satellite' && ! $blocks)) open @endif><summary><strong>Pin a field, or move a pin</strong></summary>
<form method="post" action="/admin/land/pin" class="pinning" style="margin-top:14px" data-lat="{{ $pin['start']['lat'] }}" data-lon="{{ $pin['start']['lon'] }}" data-zoom="{{ $pin['start']['zoom'] }}" data-style="{{ config('maps.style') }}">@csrf<input type="hidden" name="part" value="{{ $part }}">
<div class="fields"><label>Field<select name="plot" data-field><option value="">A new field</option>@foreach($pin['fields'] as $f)<option value="{{ $f->id }}" data-lat="{{ $f->latitude }}" data-lon="{{ $f->longitude }}" data-ha="{{ $f->hectares }}" @selected((int) old('plot', $pin['plot']) === $f->id)>{{ $f->name }}</option>@endforeach</select></label>
<label data-new>Name of the new field<input name="name" maxlength="255" value="{{ old('name') }}" placeholder="River field"></label>
<label>Size in hectares<input type="number" step="any" min="0.01" name="hectares" value="{{ old('hectares', $at?->hectares) }}" placeholder="1.5"></label></div>
<div class="row"><button type="button" class="btn alt sm" data-locate hidden>{{ icon('flag', 16) }} I am standing in the field</button></div>
<p class="small" data-said role="status"></p><ul class="list found" hidden></ul>
@if($pin['map'])<div class="mapbox"><div data-map role="application" aria-label="Map. Tap the middle of your field"></div><span class="credit">OpenFreeMap © OpenMapTiles, data from OpenStreetMap</span></div><p class="small muted">Put the pin in the middle of the field, not at the gate.</p>@endif
<details @if(! $pin['map']) open @endif><summary>GPS coordinates</summary><div class="fields" style="margin-top:10px"><label>Latitude<input type="number" step="any" min="-90" max="90" name="latitude" value="{{ old('latitude', $at?->latitude) }}" placeholder="-17.829"></label><label>Longitude<input type="number" step="any" min="-180" max="180" name="longitude" value="{{ old('longitude', $at?->longitude) }}" placeholder="31.052"></label></div><p class="small muted"><button type="button" class="link small" data-unpin>Remove the pin</button></p></details>
<button class="btn">Save the place</button></form></details>
@endif
</div>
@endsection
