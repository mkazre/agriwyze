@extends('layouts.admin')
@section('title', 'Getting started')
@section('body')
@php($done = collect($steps)->where('done', true)->count())
<div class="stack">
<div class="card nudge"><span class="ic">{{ icon('flag', 24) }}</span><div><span class="small">Guided tour</span><h2>{{ $tour['done'] ? 'See the tour again' : ($tour['at'] ? 'Carry on with the tour' : 'Take the tour') }}</h2><p>First the settings that matter, then every tool you have, one page at a time.</p></div><a class="btn gold" href="{{ $resume }}">{{ $tour['at'] ? 'Carry on' : 'Start' }}</a></div>
<div class="cols">
<div class="card"><div class="row between"><h2>Your setup</h2><span class="small muted">{{ $done }} of {{ count($steps) }} done</span></div><div class="meter"><i style="width:{{ round($done / max(1, count($steps)) * 100) }}%"></i></div>
<ul class="list">@foreach($steps as $s)<li><div>@if($s['done'])<s class="muted">{{ $s['title'] }}</s>@else<strong>{{ $s['title'] }}</strong>@if($s['must']) <span class="tag warning">Do this first</span>@endif<div class="small muted">{{ $s['why'] }}</div>@endif</div>@if($s['done'])<span class="tag good">{{ icon('check', 14) }} Done</span>@elseif($s['key'] !== 'phone')<a class="btn sm" href="{{ $s['url'] }}">Do it</a>@endif</li>@endforeach</ul></div>
<div class="card"><h2>How much do you want to see?</h2><p class="muted">You decide. This changes only your own menu.</p><form method="post" action="/admin/journey" class="stack">@csrf<input type="hidden" name="do" value="level">@foreach([1 => ['The basics', 'Daily work, Doctor, feeding, money in and out.'], 2 => ['More', 'Adds stock, sales, reports, animals and harvests.'], 3 => ['Everything', 'All tools, also for bookkeepers.']] as $n => [$t, $s])<label class="pick"><input type="radio" name="level" value="{{ $n }}" @checked($user->level === $n)>{{ $t }}<span>{{ $s }}</span></label>@endforeach<button class="btn">Save</button></form></div>
</div>
@if($hidden->isNotEmpty())<div class="card" id="more"><h2>Tools waiting for you</h2><p class="muted">We show these when your records say they will help. Open any of them now if you like.</p><ul class="list">@foreach($hidden as $l)<li><div><strong>{{ icon($l[3], 18) }} {{ $l[1] }}</strong><div class="small muted">{{ $l[6] }}</div></div><form method="post" action="/admin/journey">@csrf<input type="hidden" name="do" value="open"><input type="hidden" name="url" value="{{ $l[0] }}"><button class="btn sm alt">Add to my menu</button></form></li>@endforeach</ul></div>@endif
</div>
@endsection
