@extends('layouts.admin')
@section('title', 'Lessons')
@section('body')
<div class="stack"><div class="card"><p>Ten minutes each. Read, answer five questions, and get a certificate that a buyer, a bank or an employer can check.</p><p><strong>{{ $mine->whereNotNull('passed_at')->count() }}</strong> of {{ count($lessons) }} passed</p></div>
<div class="grid g3">@foreach($lessons as $k => $l)<div class="card"><h2>{{ icon($l['icon']) }} <a href="/admin/lessons/{{ $k }}">{{ $l['name'] }}</a></h2><p>{{ $l['about'] }}</p>@if($mine[$k]->passed_at ?? null)<span class="tag good">{{ icon('check', 13) }} Passed, {{ $mine[$k]->best }}%</span>@else<a class="btn sm alt" href="/admin/lessons/{{ $k }}">Start</a>@endif</div>@endforeach</div></div>
@endsection
