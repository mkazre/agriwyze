@extends($layout)
@section('title', $side === 'farm' ? $c->buyer->shownName() : $c->farm->name)
@section('body')
<div class="stack"><a class="card tile" href="{{ $side === 'farm' ? "/admin/market/{$c->listing_id}" : $c->listing->path() }}"><span class="ic">{{ icon($c->listing->def()['icon'], 24) }}</span><span><strong>{{ $c->listing->title }}</strong><br><span class="small muted">{{ money($c->listing->price) }} a {{ $c->listing->unit }}</span></span></a>
@foreach($c->messages as $m)<div class="bubble @if($m->from_farm === ($side === 'farm')) staff @endif"><span class="small muted">{{ $m->from_farm ? $c->farm->name : $c->buyer->shownName() }}, {{ $m->created_at->diffForHumans() }}</span><pre>{{ $m->body }}</pre></div>@endforeach
@if($c->blocked)<div class="note warn">This conversation is closed.</div>@else<form method="post" action="{{ $base }}/{{ $c->id }}" class="card stack">@csrf<label>Your message<textarea name="body" required maxlength="2000"></textarea></label><button class="btn">Send</button></form>@endif
@if($side === 'farm')<form method="post" action="{{ $base }}/{{ $c->id }}">@csrf<input type="hidden" name="do" value="close"><button class="btn sm alt">{{ $c->blocked ? 'Open it again' : 'Close this conversation' }}</button></form>@endif
<p class="small muted">Never send a password, a PIN or a sign-in code to anyone.</p></div>
@endsection
