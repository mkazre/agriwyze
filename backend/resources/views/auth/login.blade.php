@extends('layouts.site')
@section('title', 'Sign in')
@section('body')
<main class="auth"><div class="card"><h1 style="margin-bottom:14px">Sign in</h1>@include('parts.messages')
<form method="post" class="fields">@csrf

<label class="wide">Email<input type="email" name="email" required autocomplete="email" value="{{ old('email') }}"></label><label class="wide">Password<input type="password" name="password" required autocomplete="current-password"></label>
<label class="wide"><input type="checkbox" name="remember" value="1">Keep me signed in</label>
<button class="btn wide">Sign in</button></form>
<p class="small">New here? <a href="/register">Create your farm</a></p></div></main>
@endsection
