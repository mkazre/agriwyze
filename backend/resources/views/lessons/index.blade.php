@extends('layouts.admin')
@section('title', 'Lessons')
@section('body')
@php($done = fn ($c) => $passes->only(array_keys($c['lessons']))->count())
<div class="stack">@include('parts.art', ['name' => 'learn', 'class' => 'art top', 'load' => 'eager', 'alt' => 'A farmer teaches others at a board'])
<div class="card"><h2>{{ number_format($count) }} lessons for {{ $all->count() - 1 }} animals and crops</h2><p>A few minutes each. Read, answer the questions, and get a certificate that a buyer, a bank or an employer can check. The first lesson of every course is free.</p>
<form method="get" class="fields"><label>Find a lesson<input type="search" name="q" value="{{ $q }}" maxlength="60" placeholder="Worms, seedlings, storing maize"></label><button class="btn alt">{{ icon('search', 18) }} Search</button></form></div>
@if($found !== null)<h2>{{ $found->count() }} {{ Str::plural('lesson', $found->count()) }} for "{{ $q }}"</h2><div class="grid g3">@forelse($found as $k => $l)<div class="card go"><p class="eyebrow">{{ $l['course'] }}</p><h3><a href="/admin/lessons/{{ $k }}">{{ $l['name'] }}</a></h3><p>{{ $l['about'] }}</p></div>@empty<div class="card empty">No lesson has these words. Try one word, such as "feed".</div>@endforelse</div>
@else
@php($groups = $all->groupBy('group', true)) @if($farmed->isNotEmpty())@php($groups = collect(['For what you farm' => $all->only($farmed->all())])->merge($groups))@endif
@foreach($groups as $g => $list)<h2>{{ $g }}</h2><div class="grid g3">@foreach($list as $k => $c)<div class="card go course">@include('parts.art', ['name' => "course-$k"])<h3><a href="/admin/lessons/course/{{ $k }}">{{ $c['name'] }}</a></h3><p>{{ $c['about'] }}</p><p class="row">@if($passes->has("course:$k"))<span class="tag good">{{ icon('check', 13) }} Certificate</span>@elseif($done($c))<span class="tag good">{{ $done($c) }} of {{ count($c['lessons']) }} passed</span>@else<span class="tag">{{ count($c['lessons']) }} lessons</span>@endif @if($courses->owns($k))<span class="tag good">{{ $c['free'] ? 'Free' : 'Open' }}</span>@else<span class="tag">{{ icon('lock', 13) }} First one free</span>@endif</p></div>@endforeach</div>@endforeach
@if($price['one'] > 0 && ! $courses->mine()['all'])@include('parts.course-buy')@elseif($until = $courses->mine()['until'])<p class="small muted">All courses are open for your farm until {{ $until->format('j F Y') }}.</p>@endif @endif
<p class="small muted">A course teaches good practice. It does not replace a vet. For doses and waiting days always use your treatment list and the label.</p></div>
@endsection
