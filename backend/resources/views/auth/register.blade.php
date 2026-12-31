@extends('layouts.site')
@section('title', 'Create your farm')
@section('body')
<main class="auth" style="max-width:620px"><div class="card"><h1>Create your farm</h1><p class="muted" style="margin-bottom:14px">Free to try. No card needed.</p>@include('parts.messages')
<form method="post" class="fields">@csrf
<fieldset class="wide plainset"><legend>Who do you farm for?</legend><div class="grid g3">@foreach(['home' => ['My family', 'Grow and raise food for our own table, and spend less.'], 'market' => ['A business', 'Sell for profit, with full records and accounts.'], 'both' => ['Both', 'We eat some and sell the rest.']] as $k => [$t, $s])<label class="pick"><input type="radio" name="purpose" value="{{ $k }}" @checked(old('purpose', request('for', 'both')) === $k)>{{ $t }}<span>{{ $s }}</span></label>@endforeach</div></fieldset>
<fieldset class="wide plainset"><legend>How much farming have you done?</legend><div class="grid g2">@foreach(['new' => ['I am starting out', 'Fewer buttons and more explaining. New tools appear as you go.'], 'experienced' => ['I have done this for years', 'Every tool from the first day.']] as $k => [$t, $s])<label class="pick"><input type="radio" name="experience" value="{{ $k }}" @checked(old('experience', 'new') === $k)>{{ $t }}<span>{{ $s }}</span></label>@endforeach</div></fieldset>
<label>Your name<input name="name" required autocomplete="name" value="{{ old('name') }}"></label><label>Farm name<input name="farm" required value="{{ old('farm') }}"></label><label>District or region<input name="region" value="{{ old('region') }}" placeholder="Goromonzi"></label>
<label>Package to try<select name="package">@foreach($packages as $p)<option value="{{ $p->slug }}" @selected(old('package', $chosen ?? $packages->firstWhere('highlight', true)?->slug) === $p->slug)>{{ $p->name }}, {{ $p->price_month > 0 ? '$'.(float) $p->price_month.' a month' : 'free' }}{{ $p->trial_days ? ", {$p->trial_days} days free" : '' }}</option>@endforeach</select></label>
<label>Email<input type="email" name="email" required autocomplete="email" value="{{ old('email') }}"></label><label>Password, at least 8 characters<input type="password" name="password" minlength="8" required autocomplete="new-password"></label>
<input type="hidden" name="timezone" data-zone><button class="btn wide">Create my farm</button></form>
<p class="small">Already registered? <a href="/login">Sign in</a></p></div></main>
@endsection
