@extends('layouts.admin')
@section('title', 'Today')
@section('actions')<a class="btn" href="/admin/enterprises">Start something new</a><a class="btn gold" href="/admin/doctor">Scan a plant or animal</a>@endsection
@section('body')
<div class="stack">
@foreach($alerts as $a)<div class="note {{ $a->level === 'critical' ? 'bad' : 'warn' }} row" style="justify-content:space-between;margin:0"><div><strong>{{ $a->title }}</strong><div>{{ $a->body }}</div></div><form method="post" action="/admin/alerts/{{ $a->id }}/resolve">@csrf<button class="btn sm alt">Mark as handled</button></form></div>@endforeach
@if($finance)<div class="grid g4">
<div class="card stat"><span>Cash on hand</span><b>{{ money($cash) }}</b></div><div class="card stat"><span>Income this month</span><b>{{ money($month['total_income']) }}</b></div><div class="card stat"><span>Costs this month</span><b>{{ money($month['total_cost']) }}</b></div><div class="card stat"><span>Profit this month</span><b>{{ money($month['net']) }}</b></div><div class="card stat"><span>Customers owe you</span><b>{{ money($owed) }}</b></div>
</div>@endif
<div class="grid g2">
<div class="card"><h2>Reminders today</h2><ul class="list">@forelse($reminders as $r)<li><div>@if($r['done'])<s class="muted">{{ $r['title'] }}</s>@else<strong>{{ $r['title'] }}</strong>@if($r['details'])<details><summary>What to do</summary><pre class="small">{{ $r['details'] }}</pre></details>@endif @endif</div><div class="row" style="flex-wrap:nowrap"><span class="tag">{{ $r['time'] }}</span>@unless($r['done'])<form method="post" action="/admin/reminders/{{ $r['id'] }}/done">@csrf<button class="btn sm alt">Done</button></form>@endunless</div></li>@empty<li class="muted">None today. Save a feeding plan or add your own.</li>@endforelse</ul><a href="/admin/m/reminders/new">Add a reminder</a></div>
<div class="card"><h2>{{ $season['title'] }}: {{ lcfirst($season['name']) }}</h2><p class="muted">{{ $season['weather'] }}</p><ul class="list">@forelse(array_slice($season['jobs'], 0, 4) as $j)<li><div><strong>{{ $j['title'] }}</strong><div class="small muted">{{ $j['why'] }}</div></div></li>@empty<li class="muted">No special jobs for what you farm this month.</li>@endforelse</ul><a href="/admin/season">See the farming year</a></div>
<div class="card"><h2>Next 7 days</h2><ul class="list">@forelse($tasks as $t)<li><div><strong>{{ $t->title }}</strong><div class="small muted">{{ $t->cycle?->name }}</div></div><div class="row"><span class="tag {{ $t->due_on->lt(today()) ? 'critical' : ($t->due_on->isToday() ? 'warning' : '') }}">{{ $t->due_on->lt(today()) ? 'Late, ' : '' }}{{ $t->due_on->isToday() ? 'Today' : $t->due_on->format('j M') }}</span><form method="post" action="/admin/tasks/{{ $t->id }}/done">@csrf<button class="btn sm alt">Done</button></form></div></li>@empty<li class="muted">Nothing due. Tasks appear here when you start a cycle.</li>@endforelse</ul></div>
@if($finance)<div class="card"><h2>Income and cost</h2>@include('parts.bars', ['months' => $monthly])</div>@endif
</div>
@if($low->isNotEmpty() || $expiring->isNotEmpty())<div class="card"><h2>Stock to act on</h2><ul class="list">@foreach($low as $i)<li><span>{{ $i->name }}: {{ round($i->on_hand, 1) }} {{ $i->unit }} left</span><span class="tag warning">! Reorder</span></li>@endforeach @foreach($expiring as $i)<li><span>{{ $i->name }}</span><span class="tag critical">Expires {{ $i->expires_on->format('j M Y') }}</span></li>@endforeach</ul></div>@endif
<h2>Running now</h2>
@forelse($cycles as [$c, $m])<div class="card"><div class="row" style="justify-content:space-between;margin-bottom:10px"><h3>{{ $c->definition()['icon'] ?? '' }} <a href="/admin/cycles/{{ $c->id }}">{{ $c->name }}</a></h3><span class="muted small">{{ $c->definition()['name'] ?? '' }}</span></div><div class="grid g4">@include('parts.kpis', ['kpis' => array_slice(array_filter($m['kpis'], fn ($k) => $finance || $k['unit'] !== 'money'), 0, 5)])</div></div>
@empty<div class="card empty">Nothing is running yet. <a href="/admin/enterprises">Choose what you farm</a> to get a task calendar, records and costs.</div>@endforelse
</div>
@endsection
