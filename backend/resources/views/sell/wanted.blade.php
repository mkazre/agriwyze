@extends('layouts.admin')
@section('title', 'What buyers look for')
@section('body')
@if($list->isEmpty())<div class="card empty">No buyer looks for what you farm today. We tell you when one does.</div>@endif
<div class="grid g2">@foreach($list as $w)<div class="card"><h2>{{ icon($w->def()['icon']) }} {{ $w->title }}</h2><p><strong>{{ units($w->quantity, $w->unit) }}</strong>{{ $w->price ? ', up to '.money($w->price).' each' : '' }}{{ $w->place ? ', '.$w->place : '' }}{{ $w->by_on ? ', by '.$w->by_on->format('j F') : '' }}</p>@if($w->body)<p class="muted">{{ $w->body }}</p>@endif
@isset($sent[$w->id])<span class="tag good">{{ icon('check', 13) }} You answered</span>@endisset
@php($fit = $mine->where('category', $w->category))@if($fit->isNotEmpty())<form method="post" action="/admin/market/wanted/{{ $w->id }}" class="fields" style="margin-top:10px">@csrf<label>Answer with<select name="listing">@foreach($fit as $l)<option value="{{ $l->id }}">{{ $l->title }}, {{ money($l->price) }}</option>@endforeach</select></label><button class="btn sm">Tell this buyer</button></form>@else<p><a class="btn sm alt" href="/admin/market/new">Put it up for sale first</a></p>@endif</div>@endforeach</div>
@endsection
