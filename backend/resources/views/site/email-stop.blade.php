@extends('layouts.site')
@section('title', 'Your emails')
@section('body')
<main class="auth" style="max-width:520px"><div class="card"><h1 style="margin-bottom:10px">{{ $on ? ($asked ? 'It is on again' : 'Stop this email?') : 'This email is off' }}</h1>
<p>{{ $on ? ($asked ? '"'.$name.'" will come again' : 'You will no longer get "'.$name.'"') : 'You no longer get "'.$name.'"' }}{{ $farm ? ' for '.$farm : '' }}. Your other emails stay as they are.</p>
<form method="post" action="{{ request()->getRequestUri() }}">@if($on && ! $asked)<button class="btn">Stop it</button>@elseif(! $on)<input type="hidden" name="again" value="1"><button class="btn alt">Switch it on again</button>@endif</form>
<p class="small">You can choose each email and its time in your farm, under <a href="/admin/emails">Emails</a>.</p></div></main>
@endsection
