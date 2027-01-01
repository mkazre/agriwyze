@extends('layouts.admin')
@section('title', $l['name'])
@section('body')
<div class="stack lesson"><p class="small"><a href="/admin/lessons">Lessons</a> / <a href="/admin/lessons/course/{{ $course }}">{{ $c['name'] }}</a> / lesson {{ $n }} of {{ $of }}</p>
@if(session('quiz') !== null && ! session('good'))<div class="note warn"><strong>{{ session('quiz') }}%. You may have one mistake.</strong> Read these again, then try once more:<ul>@foreach(session('wrong') as [$q, $why])<li><strong>{{ $q }}</strong> {{ $why }}</li>@endforeach</ul></div>@endif
@if($pass)<div class="card"><h2>You passed</h2>@if($whole)<p>You finished the whole course. Its certificate has the code <strong>{{ $whole->code }}</strong>, and anyone can check it at <code>{{ \App\Support\Instance::central('/c/'.$whole->code) }}</code></p>@else<p>Your certificate for this lesson has the code <strong>{{ $pass->code }}</strong>. Anyone can check it at <code>{{ \App\Support\Instance::central('/c/'.$pass->code) }}</code></p>@endif @if($next)<a class="btn" href="/admin/lessons/{{ $next }}">Next lesson</a>@else<a class="btn alt" href="/admin/lessons">Find another course</a>@endif</div>@endif
@include('parts.art', ['name' => $key, 'class' => 'art top', 'load' => 'eager'])<p class="lead">{{ $l['about'] }}</p>
@if($may)
@foreach($l['parts'] as $i => [$title, $text])<div class="card"><h2>{{ $title }}</h2>@foreach((array) $text as $t)<p>{{ $t }}</p>@endforeach</div>@if($i === 0)@include('parts.art', ['name' => "how-$key", 'class' => 'art how', 'alt' => 'A drawing that shows how to do it'])@endif @endforeach
@if($l['theme'])@php([$_, $url, $say] = \App\Support\Lessons::THEMES[$l['theme']])<div class="card row between"><span><strong>Do it on your farm</strong></span><a class="btn alt" href="{{ $url }}">{{ $say }}</a></div>@endif
<form method="post" class="card stack">@csrf<h2>What do you remember?</h2>@foreach($l['quiz'] as $i => [$q, $a])<fieldset class="plainset"><legend>{{ $i + 1 }}. {{ $q }}</legend>@foreach($a as $j => $t)<label class="opt"><input type="radio" name="a[{{ $i }}]" value="{{ $j }}" required @checked(old("a.$i") !== null && (int) old("a.$i") === $j)> {{ $t }}</label>@endforeach</fieldset>@endforeach<button class="btn">See how I did</button></form>
@else
<div class="card"><h2>In this lesson</h2><ul>@foreach($l['parts'] as [$title])<li>{{ $title }}</li>@endforeach<li>{{ count($l['quiz']) }} questions, and a certificate</li></ul></div>@include('parts.course-buy', ['course' => $course, 'name' => $c['name']])
@endif</div>
@endsection
