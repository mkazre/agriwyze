@extends('layouts.buyer')
@section('title', isset($f['category']) ? config("market.items.{$f['category']}.name").' for sale' : 'Buy straight from the farm')
@section('actions')@auth<a class="btn alt" href="/buyer/saved#want">{{ icon('search', 18) }} Say what you want</a>@endauth @endsection
@section('body')
@php($items = collect(config('market.items')))
<div class="stack">
<form method="get" class="card"><div class="fields"><label>What do you look for?<input type="search" name="q" value="{{ $f['q'] ?? '' }}" maxlength="60" placeholder="Goats, eggs, tomatoes"></label>
<label>Kind<select name="category"><option value="">Everything</option>@foreach(config('market.groups') as $g => $n)<optgroup label="{{ $n }}">@foreach($items->where('group', $g) as $k => $i)<option value="{{ $k }}" @selected(($f['category'] ?? '') === $k)>{{ $i['name'] }}{{ isset($counts[$k]) ? " ({$counts[$k]})" : '' }}</option>@endforeach</optgroup>@endforeach</select></label>
<button class="btn">{{ icon('search', 18) }} Search</button></div>
<details style="margin-top:12px" @if(array_intersect_key(array_filter($f), array_flip(['place', 'max', 'when', 'sort', 'bring']))) open @endif><summary>Town, price and more</summary><div class="fields" style="margin-top:12px"><label>Town or district<input name="place" value="{{ $f['place'] ?? '' }}" maxlength="60" placeholder="Marondera"></label>
<label>Highest price<input type="number" name="max" min="0" step="0.01" value="{{ $f['max'] ?? '' }}"></label>
<label>When<select name="when"><option value="">Now or later</option><option value="now" @selected(($f['when'] ?? '') === 'now')>Ready now</option><option value="ahead" @selected(($f['when'] ?? '') === 'ahead')>Order ahead</option></select></label>
<label>Show first<select name="sort"><option value="">Newest</option><option value="near" @selected(($f['sort'] ?? '') === 'near')>Closest to me</option><option value="cheap" @selected(($f['sort'] ?? '') === 'cheap')>Lowest price</option></select></label>
<label><input type="checkbox" name="bring" value="1" @checked($f['bring'] ?? false)>Delivers</label></div></details></form>
@if(($f['sort'] ?? '') === 'near' && ! $at)<div class="note warn">We do not know where you are yet. @auth<a href="/buyer">Type your town under Account</a>@else<a href="/login">Sign in</a>, then type your town under Account @endauth.</div>@endif
@unless($f)<nav class="chips" aria-label="Kinds">@foreach(config('market.groups') as $g => $n)<a href="/market?group={{ $g }}">{{ $n }}</a>@endforeach</nav>@endunless
@if($list->isEmpty())<div class="card empty"><p>{{ $f ? 'Nothing fits this search today.' : 'Nothing is for sale yet.' }}</p>@auth<p>Say what you want, and farms that grow it can answer you.</p><p><a class="btn" href="/buyer/saved#want">Say what you want</a></p>@endauth</div>
@else<div class="grid g4 products">@foreach($list as $l)@include('parts.listing')@endforeach</div>{{ $list->links('parts.pages') }}@endif
@auth @if(array_diff_key($f, ['sort' => 1]))<form method="post" action="/buyer/searches" class="card row between">@csrf @foreach($f as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach<span>Get a message when something new fits this search.</span><button class="btn alt">{{ icon('bell', 18) }} Tell me</button></form>@endif @endauth
<p class="small muted">Farms set their own prices. You pay the farm directly, and only after it has agreed. Look at animals and produce before you pay in full.</p>
@guest<div class="card nudge"><span class="ic">{{ icon('store', 24) }}</span><div><strong>Do you farm?</strong><p>Put your animals, eggs or harvest here in a few minutes, straight from your records.</p></div><a class="btn gold" href="/register">Sell from my farm</a></div>@endguest
</div>
@endsection
