@extends('layouts.admin')
@section('title', 'Getting started')
@section('body')
<div class="stack"><div class="card nudge"><span class="ic">{{ icon('flag', 24) }}</span><div><span class="small">Guided tour</span><h2>{{ $tour['done'] ? 'See the tour again' : 'Learn the administration panel' }}</h2><p>First what must be set before you open, then each page.</p></div><a class="btn gold" href="{{ $resume }}">{{ $tour['at'] ? 'Carry on' : 'Start' }}</a></div>
<div class="card"><h2>Before you open to customers</h2><ul class="list">@foreach($steps as $s)<li><div>@if($s['done'])<s class="muted">{{ $s['title'] }}</s>@else<strong>{{ $s['title'] }}</strong>@if($s['must']) <span class="tag warning">Needed</span>@endif<div class="small muted">{{ $s['why'] }}</div>@endif</div>@if($s['done'])<span class="tag good">{{ icon('check', 14) }} Done</span>@elseif($s['url'] !== '/platform/start')<a class="btn sm" href="{{ $s['url'] }}">Do it</a>@endif</li>@endforeach</ul></div></div>
@endsection
