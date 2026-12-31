@extends('layouts.admin')
@section('title', 'Say it')
@section('body')
<div class="cols"><div class="card"><h2>What happened?</h2><p class="muted">Say or type it in your own words. We turn it into records, and you check them before anything is saved.</p>
<form method="post" enctype="multipart/form-data" class="stack">@csrf @if($voice)<div data-voice><label>Voice note<input type="file" name="voice" accept="audio/*"></label></div>@endif
<label>{{ $voice ? 'Or type it' : 'Type it, or use the microphone on your keyboard' }}<textarea name="words" rows="4" maxlength="1500" placeholder="Collected 42 eggs and two hens died. Paid 30 dollars for feed.">{{ old('words') }}</textarea></label><button class="btn" data-wait="Listening">{{ icon('check', 18) }} Write it down</button></form>
<p class="small muted">It understands eggs, milk, deaths, feed, water, weights, rain, harvests, money in and out, new jobs, jobs done and reminders. {{ $voice ? 'We delete a voice note as soon as its words are written down.' : '' }}</p></div>
<div class="card"><h2>Last ones</h2>@if($list->isEmpty())<p class="empty">Nothing yet.</p>@else<ul class="list">@foreach($list as $s)<li><span><a href="/admin/say/{{ $s->id }}">{{ $s->words ? Str::limit($s->words, 90) : 'Voice note' }}</a><br><span class="small muted">{{ $s->created_at->diffForHumans() }}{{ $s->source === 'whatsapp' ? ', by WhatsApp' : '' }}</span></span><span class="tag {{ ['saved' => 'good', 'failed' => 'critical', 'ready' => 'warning'][$s->status] ?? '' }}">{{ ['saved' => 'Saved', 'failed' => 'Not understood', 'ready' => 'Check it'][$s->status] ?? 'Listening' }}</span></li>@endforeach</ul>@endif</div></div>
@endsection
