@extends('layouts.admin')
@section('title', $r->body['headline'] ?? 'Report')
@section('actions')<button class="btn alt noprint" type="button" onclick="print()">{{ icon('printer', 18) }} Print</button>@endsection
@section('body')
@php($b = $r->body)
<div class="stack">
<div class="card"><p class="small muted">{{ $r->theme === 'all' ? 'The whole farm' : \App\Services\Insights::THEMES[$r->theme][0] }}, {{ $r->created_at->format('j F Y') }}. Written by Agriwyze AI from your records.</p><p class="lead">{{ $b['summary'] }}</p></div>
<div class="card"><h2>What we found</h2><ul class="list insights">@foreach($b['findings'] as $x)@php($lv = ['critical' => ['critical', 'Act now'], 'warning' => ['warning', 'Watch'], 'good' => ['good', 'Going well'], 'info' => ['', 'Good to know']][$x['level']] ?? ['', 'Note'])<li><div class="grow"><span class="tag {{ $lv[0] }}">{{ $lv[1] }}</span> <span class="small muted">{{ \App\Services\Insights::THEMES[$x['theme']][0] ?? '' }}</span><h3>{{ $x['title'] }}</h3><p>{{ $x['explanation'] }}</p>@if($x['evidence'])<p class="small muted">From your records: {{ $x['evidence'] }}</p>@endif<p><strong>What to do:</strong> {{ $x['action'] }}</p>@if($x['money_effect'])<p class="small"><strong>What it is worth:</strong> {{ $x['money_effect'] }}</p>@endif</div></li>@endforeach</ul></div>
<div class="grid g2">@if($b['season'])<div class="card"><h2>{{ icon('calendar', 20) }} This time of year</h2><p>{{ $b['season'] }}</p></div>@endif @if($b['place'])<div class="card"><h2>{{ icon('flag', 20) }} Your area</h2><p>{{ $b['place'] }}</p></div>@endif</div>
@if($b['plan'])<div class="card"><div class="row between"><h2>Your plan</h2><form method="post" action="/admin/insights/{{ $r->id }}/plan" class="noprint">@csrf<button class="btn sm">{{ icon('plus', 16) }} Put these on my job list</button></form></div><div class="grid g2">@foreach($b['plan'] as $w)<div><h3>Week {{ $w['week'] }}</h3><ul>@foreach($w['jobs'] as $j)<li>{{ $j }}</li>@endforeach</ul></div>@endforeach</div></div>@endif
@if($b['missing'])<div class="card"><h2>Write these down for a better report</h2><ul>@foreach($b['missing'] as $x)<li>{{ $x }}</li>@endforeach</ul></div>@endif
<p class="small muted">AI can make mistakes. Check a big decision with someone you trust, or <a href="/admin/support">ask our team</a>.</p>
</div>
@endsection
