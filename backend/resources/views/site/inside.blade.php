@extends('layouts.site')
@section('title', $page['name'])
@section('description', $page['short'])
@section('body')
@php($in = auth()->check())
<section class="pagehero tone-{{ $page['tone'] }}"><div class="wrap"><div class="rise"><p class="eyebrow">{{ icon($page['icon'], 18) }} {{ $page['name'] }}</p><h1>{{ $page['title'] }}</h1><p class="lead">{{ $page['lead'] }}</p>
<div class="row">@if($in)<a class="btn gold" href="{{ $page['open'] }}">Open it in my farm</a>@else<a class="btn gold" href="/register">Create my farm, free</a><a class="btn see" href="{{ $page['open'] }}">I have an account</a>@endif</div>
@unless($in)<p class="small">No card needed. It opens as soon as you have signed up.</p>@endunless</div>
<div class="stand rise">@include('parts.picture', ['name' => $page['image'], 'alt' => $page['alt'], 'class' => 'cutout'.($page['image'] === 'farmers' ? ' tall' : ''), 'eager' => true])</div></div></section>
<section class="band white"><div class="wrap"><h2>What it does for you</h2><div class="gains">@foreach($page['gains'] as [$ic, $name, $text])<div><span class="ic">{{ icon($ic, 24) }}</span><h3>{{ $name }}</h3><p>{{ $text }}</p></div>@endforeach</div></div></section>
<section class="band"><div class="wrap peek"><div><p class="eyebrow">A small look inside</p>@include('site.peek.'.$what)</div></div></section>
<section class="band white"><div class="wrap"><h2>How it works</h2><ol class="steps">@foreach($page['steps'] as [$name, $text])<li><h3>{{ $name }}</h3><p>{{ $text }}</p></li>@endforeach</ol></div></section>
<section class="band"><div class="wrap asks"><h2>Good questions</h2><div>@foreach($page['ask'] as [$q, $a])<details class="card"><summary>{{ $q }}</summary><p>{{ $a }}</p></details>@endforeach<p class="muted">Something else? <a href="/contact">Ask our team</a>.</p></div></div></section>
@include('parts.start')
<section class="band white"><div class="wrap"><h2>Also inside</h2><div class="grid g3 insides">@foreach($others as $p)@include('parts.inside-card')@endforeach</div></div></section>
@endsection
