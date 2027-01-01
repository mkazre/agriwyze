@extends('layouts.site')
@section('title', 'Certificate')
@section('body')
<main class="wrap stack" style="padding:24px 0 50px">@if(! $p)<h1>No certificate has this code</h1><p>Check the letters and numbers, and try again.</p>@else<div class="card" style="text-align:center;padding:48px 24px"><p class="eyebrow">{{ config('farm.brand') }} certificate</p><h1>{{ $p->name }}</h1><p class="lead">{{ $course ? 'finished the course' : 'passed the lesson' }}</p><h2>{{ $name }}</h2>@if($course)<p>{{ count($course['lessons']) }} lessons</p>@endif<p>on {{ $p->passed_at->format('j F Y') }}, with {{ $p->best }}%</p><p class="small muted">Code {{ $p->code }}. This page shows that the certificate is real. It is a short course, not a state qualification.</p></div><div><button class="btn alt" onclick="print()">Print</button></div>@endif</main>
@endsection
