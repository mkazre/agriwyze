@extends('layouts.site')
@section('title', 'Confirm your email')
@section('body')
<main class="auth"><div class="card">@if($done)<h1>Thank you</h1><p>{{ $email }} is confirmed. Your emails will come here.</p><a class="btn" href="{{ $buyer ? '/buyer' : '/admin' }}">{{ $buyer ? 'Open my buying page' : 'Open my farm' }}</a>
@else<h1>Is this your address?</h1><p>{{ $email }}</p><form method="post">@csrf<button class="btn">Yes, this is my address</button></form><p class="small muted">If you did not make an account with us, close this page.</p>@endif</div></main>
@endsection
