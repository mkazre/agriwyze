@extends('layouts.site')
@section('title', 'Contact us')
@section('description', 'Ask us about packages, your farm account or having something built.')
@section('body')
<section class="pagehero tone-leaf"><div class="wrap"><div class="rise"><p class="eyebrow">{{ icon('chat', 18) }} Contact us</p><h1>Talk to people who know farming</h1><p class="lead">Ask about packages, your account, the store or a building you have in mind. Write to us here, and a person from our team will answer.</p></div><div class="stand rise">@include('parts.picture', ['name' => 'farmers', 'alt' => 'Two farmers, one with a hoe and one with a basket of vegetables', 'class' => 'cutout tall', 'sizes' => '420px', 'eager' => true])</div></div></section>
<section class="band"><div class="wrap contactgrid"><div class="card"><h2>Send a message</h2>@include('parts.messages')
<form method="post" action="/contact" class="fields">@csrf
<label>Your name<input name="name" required maxlength="120" autocomplete="name" value="{{ old('name', auth()->user()?->name) }}"></label>
<label>Your phone or email<input name="contact" required maxlength="190" value="{{ old('contact', auth()->user()?->email) }}"></label>
<label class="wide">What is it about?<select name="about">@foreach(['Packages and prices', 'My account', 'The farm store', 'Building something on my farm', 'Selling through your store', 'Something else'] as $o)<option @selected(old('about', $about) === $o)>{{ $o }}</option>@endforeach</select></label>
<label class="wide">Your message<textarea name="message" required maxlength="4000" rows="6">{{ old('message') }}</textarea></label>
<label class="trap" aria-hidden="true">Website<input name="website" tabindex="-1" autocomplete="off"></label>
<button class="btn">Send my message</button></form></div>
<div class="stack">@if(array_filter([$set['phone'], $set['whatsapp'], $set['email'], $set['address']]))<div class="card"><h2>{{ $set['company'] ?: config('farm.brand') }}</h2><ul class="reach big">@include('parts.reach', ['size' => 22])</ul></div>@endif
<div class="card dark"><h2>Already farming with us?</h2><p>Help is quicker from inside your farm. Tap the small question mark on any instruction, ask Agriwyze AI, or send a ticket. We see your question together with what you were doing.</p><a class="btn gold" href="/admin/support">Open help in my farm</a></div></div></div></section>
@endsection
