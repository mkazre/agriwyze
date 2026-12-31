@extends('layouts.buyer')
@section('title', 'Buy straight from the farm')
@section('body')
<div class="cols"><div class="card"><h2>Make a buyer account</h2><p class="muted">Free, and always will be for buyers.</p><form method="post" action="/market/join" class="fields">@csrf
<label>Your name<input name="name" required maxlength="120" autocomplete="name" value="{{ old('name') }}"></label><label>Your town or district<input name="place" maxlength="120" value="{{ old('place') }}" placeholder="Harare"></label>
<label>Email<input type="email" name="email" required autocomplete="email" value="{{ old('email') }}"></label><label>Password, at least 8 characters<input type="password" name="password" minlength="8" required autocomplete="new-password"></label>
<label class="wide">Who do you buy for?<select name="kind">@foreach(config('market.buyers') as $k => $n)<option value="{{ $k }}" @selected(old('kind') === $k)>{{ $n }}</option>@endforeach</select></label>
<label class="wide"><input type="checkbox" name="terms" value="1" required @checked(old('terms'))>I agree to the <a href="/terms" target="_blank">terms of use</a> and the <a href="/privacy" target="_blank">privacy policy</a></label><button class="btn wide">Make my account</button></form><p class="small">Already have an account, also as a farmer? <a href="/login">Sign in</a></p></div>
<div class="card"><h2>How it works</h2><ul class="list"><li><span>{{ icon('search') }} Find animals, eggs, milk, crops and fruit near you.</span></li><li><span>{{ icon('wallet') }} Order at the farm's price, or offer your own.</span></li><li><span>{{ icon('calendar') }} Order ahead, before the harvest is in.</span></li><li><span>{{ icon('check') }} See the farm's records: age, vaccines, and when medicine is out of the body.</span></li><li><span>{{ icon('phone') }} When you both agree, you get the farm's phone number and how to pay.</span></li></ul></div></div>
@endsection
