@extends('layouts.site')
@section('title', 'No farm here')
@section('body')
<main class="auth"><div class="card"><h1>There is no farm at this address</h1><p>Check the spelling, or sign in with your email. We will find your farm for you.</p><a class="btn" href="{{ \App\Support\Instance::central('/login') }}">Sign in</a></div></main>
@endsection
