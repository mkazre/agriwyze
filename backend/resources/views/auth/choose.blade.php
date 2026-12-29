@extends('layouts.site')
@section('title', 'Choose a farm')
@section('body')
<main class="auth"><div class="card"><h1 style="margin-bottom:14px">Which farm?</h1>@include('parts.messages')<form method="post" action="/choose" class="fields">@csrf @foreach($farms as $f)<button class="btn alt wide" name="farm" value="{{ $f->id }}">{{ $f->name }}, {{ $f->pivot->role }}</button>@endforeach</form>@if(auth()->user()->is_super)<p><a href="/platform">Open administration</a></p>@endif</div></main>
@endsection
