@extends('layouts.site')
@section('title', $title)
@section('description', $title.' of '.config('farm.brand').'.')
@section('body')
<main class="wrap legal"><h1>{{ $title }}</h1><p class="muted">Last changed on {{ $date }}</p>{!! $html !!}<p class="small muted">Questions? <a href="/contact">Write to us</a>. See also our @if($what === 'privacy')<a href="/terms">terms of use</a>@else<a href="/privacy">privacy policy</a>@endif.</p></main>
@endsection
