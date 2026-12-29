@extends('layouts.site')
@section('title', 'Create your farm')
@section('body')
<main class="auth"><div class="card"><h1 style="margin-bottom:14px">Create your farm</h1>@include('parts.messages')
<form method="post" class="fields">@csrf
<label class="wide">Your name<input name="name" required autocomplete="name" value="{{ old('name') }}"></label><label class="wide">Farm name<input name="farm" required value="{{ old('farm') }}"></label><label class="wide">District or region<input name="region" value="{{ old('region') }}"></label>
<label class="wide">Why do you farm?<select name="purpose">@foreach(config('farm.purposes') as $k => $v)<option value="{{ $k }}" @selected(old('purpose', 'both') === $k)>{{ $v }}</option>@endforeach</select></label>
<label class="wide">Your experience<select name="experience">@foreach(config('farm.experience') as $k => $v)<option value="{{ $k }}" @selected(old('experience', 'new') === $k)>{{ $v }}</option>@endforeach</select></label>
<label class="wide">Email<input type="email" name="email" required autocomplete="email" value="{{ old('email') }}"></label><label class="wide">Password<input type="password" name="password" required autocomplete="new-password"></label>
<p class="wide small muted">At least 8 characters.</p>
<button class="btn wide">Create farm</button></form>
<p class="small">Already registered? <a href="/login">Sign in</a></p></div></main>
@endsection
