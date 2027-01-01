@extends('layouts.admin')
@section('title', $c['name'])
@section('body')
<div class="stack">@include('parts.art', ['name' => "course-$key", 'class' => 'art top', 'load' => 'eager', 'alt' => $c['name']])
<div class="card"><p class="lead">{{ $c['about'] }}</p>@php($n = $passes->only(array_keys($c['lessons']))->count())<div class="row between small"><span>{{ $n }} of {{ count($c['lessons']) }} lessons passed</span></div><div class="meter"><i style="width:{{ round($n / count($c['lessons']) * 100) }}%"></i></div>
@if($w = $passes["course:$key"] ?? null)<p class="note"><strong>You finished this course.</strong> Your certificate has the code <strong>{{ $w->code }}</strong>. Anyone can check it at <code>{{ \App\Support\Instance::central('/c/'.$w->code) }}</code></p>@endif</div>
<div class="grid g3">@foreach($c['lessons'] as $k => $l)@php($may = $courses->may($k))<div class="card go course">@include('parts.art', ['name' => $k])<p class="eyebrow">Lesson {{ $loop->iteration }}</p><h3><a href="/admin/lessons/{{ $k }}">{{ $l['name'] }}</a></h3><p>{{ $l['about'] }}</p><p class="row">@if(isset($passes[$k]))<span class="tag good">{{ icon('check', 13) }} Passed, {{ $passes[$k]->best }}%</span>@elseif(! $may)<span class="tag">{{ icon('lock', 13) }} In the course</span>@elseif(! $owns)<span class="tag good">Free to try</span>@else<span class="tag">Start</span>@endif</p></div>@endforeach</div>
@unless($owns)@include('parts.course-buy', ['course' => $key, 'name' => $c['name']])@endunless
<p><a href="/admin/lessons">All courses</a></p></div>
@endsection
