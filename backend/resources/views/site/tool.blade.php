@extends('layouts.site')
@section('title', $tool['name']) @section('description', $tool['about'])
@section('body')
<main class="wrap" style="padding-bottom:50px"><p><a href="/#tools">All calculators</a></p><h1>{{ $tool['name'] }}</h1><p class="muted" style="margin-bottom:18px">{{ $tool['about'] }}</p>@include('parts.tool')<p style="margin-top:20px">Want this filled in from your own records? <a href="/register">Create your farm</a>.</p></main>
@endsection
