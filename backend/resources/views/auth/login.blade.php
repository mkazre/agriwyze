@extends('layouts.site')
@section('title', 'Sign in')
@section('body')
@php($sent = session('code_sent'))
<main class="auth"><div class="card"><h1 style="margin-bottom:6px">{{ $farm ? $farm->name : 'Sign in' }}</h1><p class="muted" style="margin-bottom:14px">{{ $farm ? 'Sign in to open this farm.' : 'Use the email you signed up with. We open your own farm for you.' }}</p>@include('parts.messages')
@if($sent)
<form method="post" action="/login/code" class="fields">@csrf<input type="hidden" name="email" value="{{ old('email') }}"><label class="wide">Code from your email<input name="code" required inputmode="numeric" autocomplete="one-time-code" maxlength="6" autofocus></label><label class="wide"><input type="checkbox" name="remember" value="1">Keep me signed in</label><button class="btn wide">Sign in</button></form>
<p class="small"><a href="/login">Start again</a></p>
@else
<form method="post" class="fields">@csrf
<label class="wide">Email<input type="email" name="email" required autocomplete="email" value="{{ old('email') }}"></label><label class="wide">Password<input type="password" name="password" autocomplete="current-password"></label>
<label class="wide"><input type="checkbox" name="remember" value="1">Keep me signed in</label>
<button class="btn wide">Sign in</button><button class="btn alt wide" formaction="/login/code">Email me a code instead</button></form>
@endif
<p class="small">New here? <a href="{{ \App\Support\Instance::central('/register') }}">Create your farm</a></p></div></main>
@endsection
