@extends('layouts.admin')
@section('title', $i->title)
@section('actions')<a class="btn alt" href="/admin/health?cycle={{ $i->cycle_id }}">All treatments</a>@endsection
@section('body')
<div class="stack">
<div class="card head"><span class="ic big">{{ icon(['vaccine' => 'drop', 'dip' => 'drop', 'spray' => 'leaf', 'fertiliser' => 'sprout', 'check' => 'search'][$i->kind()] ?? 'drop', 30) }}</span><div class="grow"><p class="muted">{{ $i->cycle->name }}. {{ $i->rhythm() }}.</p><p>{{ $i->why }}</p></div></div>
@if($task)<div class="card"><ul class="list">@include('parts.job', ['t' => $task, 'show' => false])</ul></div>@elseif($i->state === 'off')<div class="note">This one is switched off.</div>@endif
@if($i->product || $i->dose)<div class="note"><strong>Your own choice:</strong> {{ $i->product }}{{ $i->dose ? ($i->product ? ', ' : '').$i->dose : '' }}. Our recommendation is below.</div>@endif
@if($i->how)<div class="card"><h2>How to do it</h2><p>{{ $i->how }}</p></div>@endif
@foreach($work as $k => $w)@php($m = config("medicines.{$k}"))<div class="card"><div class="row between"><h2>{{ $m['name'] }}</h2><span class="tag {{ $loop->first ? 'good' : '' }}">{{ $loop->first ? ($i->mode === 'check' ? 'If you find it' : 'We recommend') : 'Or this one' }}</span></div>
<p class="muted small">Contains: {{ $m['active'] }}</p>
<div class="grid g3"><div class="stat"><span>How much {{ help('Dose: '.$w['rate'], $i->cycle_id) }}</span><b class="dose">{{ $w['rate'] }}</b></div><div class="stat"><span>How long</span><b class="dose">{{ $w['days'] > 1 ? $w['days'].' days in a row' : 'One time' }}</b></div><div class="stat"><span>Waiting time {{ help('Waiting time before you sell: '.$w['wait'], $i->cycle_id) }}</span><b class="dose">{{ $w['wait'] }}</b></div></div>
@if($w['total'])<p class="note" style="margin-top:12px"><strong>Worked out for you:</strong> {{ $w['total'] }}</p>@endif
@if($w['table'])<details><summary>Dose by weight</summary><table><tr><th>One animal of</th><th class="num">Give</th></tr>@foreach($w['table'] as [$a, $b])<tr><td>{{ $a }}</td><td class="num">{{ $b }}</td></tr>@endforeach</table></details>@endif
<p>{{ $m['how'] }}</p>@if($w['note'])<p>{{ ucfirst($w['note']) }}.</p>@endif @if($m['care'])<p><strong>Take care:</strong> {{ $m['care'] }}</p>@endif @if($m['vet'])<p class="tag warning">Get this from a vet</p>@endif @if($m['usual'])<p class="small muted">Brands differ in strength. Check this amount on the label first.</p>@endif</div>@endforeach
<div class="grid g2">
<details class="card fold" @if($errors->any()) open @endif><summary>Change it</summary><form method="post" action="/admin/health/{{ $i->id }}" class="fields" style="margin-top:12px">@csrf
@if($all)<label class="wide">Use this instead<select name="use"><option value="">Keep our recommendation</option>@foreach($all as $k => $m)<option value="{{ $k }}" @selected(($i->uses[0] ?? null) === $k && $i->uses)>{{ $m['name'] }} ({{ $m['active'] }})</option>@endforeach</select></label>@endif
<label>Your product's name<input name="product" value="{{ $i->product }}"></label><label>Your dose<input name="dose" value="{{ $i->dose }}"></label>
@if($task)<label>Next day<input type="date" name="next_on" min="{{ today()->toDateString() }}" value="{{ $task->due_on->max(today())->toDateString() }}"></label>@endif
@if($i->every)<label>Again every (days)<input name="every" value="{{ $i->every }}" pattern="\d{1,3}(,\d{1,3}){0,4}"></label>@endif
<label>Wait before slaughter or harvest (days)<input type="number" name="wait_days" min="0" max="365" value="{{ $i->wait_days }}"></label>@if(\App\Support\Medicine::gives($i->cycle->enterprise))<label>Wait before milk or eggs (days)<input type="number" name="milk_egg_wait_days" min="0" max="365" value="{{ $i->milk_egg_wait_days }}"></label>@endif
<div class="wide row"><button class="btn">Save</button></div></form>
<div class="row" style="margin-top:10px"><form method="post" action="/admin/health/{{ $i->id }}">@csrf<input type="hidden" name="do" value="{{ $i->state === 'off' ? 'on' : 'off' }}"><button class="btn sm alt">{{ $i->state === 'off' ? 'Switch it on' : 'I do not need this one' }}</button></form>@if($i->product || $i->dose)<form method="post" action="/admin/health/{{ $i->id }}">@csrf<input type="hidden" name="do" value="reset"><button class="btn sm alt">Back to your recommendation</button></form>@endif</div></details>
<div class="card"><h2>Done before</h2><ul class="list">@forelse($done as $t)<li><span>{{ ['clear' => 'Looked, all fine', 'skipped' => 'Skipped', 'done' => 'Done'][$t->outcome] ?? 'Done' }}</span><span class="row"><span class="small muted">{{ $t->completed_at->format('j M Y') }}</span>@if($loop->first)<form method="post" action="/admin/tasks/{{ $t->id }}/done">@csrf<button class="btn sm alt">Undo</button></form>@endif</span></li>@empty<li class="muted">Not yet.</li>@endforelse</ul></div></div>
<p class="note">{{ icon('alert') }} The label on the bottle always wins. If it says something else than we do, follow the label.</p>
</div>
@endsection
