@extends('layouts.admin')
@section('title', 'Your farms')
@section('body')
@php($here = app(\App\Support\CurrentFarm::class)->id())
<p class="muted">Each farm stands on its own: its records, money, stock, tasks, weather, team and package. Nothing you do on one changes another.</p>
<div class="stack"><div class="grid g3">@foreach($farms as $f)@php($s = $f->subscription)<div class="card"><div class="row between"><h2>{{ $f->name }}</h2>@if($f->id === $here)<span class="tag good">Open now</span>@endif</div>
<p class="muted">You are {{ $f->pivot->role === 'owner' ? 'the owner' : (in_array($f->pivot->role[0], ['a', 'e', 'i', 'o', 'u'], true) ? 'an ' : 'a ').$f->pivot->role }}.@if($f->latitude !== null) Pinned on the map.@elseif($f->region) {{ $f->region }}.@endif @if($s){{ $s->package->name }} package{{ ['trial' => ', free trial', 'ended' => ', ended', 'grace' => ', payment due', 'suspended' => ', paused'][$s->state()] ?? '' }}.@endif</p>
<p>{{ ($n = $due[$f->id] ?? 0) ? $n.' '.\Illuminate\Support\Str::plural('job', $n).' to do today' : 'Nothing to do today' }}</p>
@if($f->id !== $here)<form method="post" action="/admin/farms/{{ $f->id }}/open" data-any>@csrf<button class="btn">Open this farm</button></form>@endif</div>@endforeach</div>
@if(app(\App\Support\Access::class)->has('farms.add'))<div class="card" id="add"><h2>Add another farm</h2><p class="muted">It starts empty, with its own package and free trial. We ask a few questions about it next.</p><form method="post" action="/admin/farms" class="fields">@csrf<label>Farm name<input name="name" required maxlength="120" value="{{ old('name') }}"></label><label>Package to try<select name="package">@foreach($packages as $p)<option value="{{ $p->slug }}" @selected(old('package', $packages->firstWhere('highlight', true)?->slug) === $p->slug)>{{ $p->name }}, {{ $p->price_month > 0 ? '$'.(float) $p->price_month.' a month' : 'free' }}{{ $p->trial_days ? ", {$p->trial_days} days free" : '' }}</option>@endforeach</select></label><button class="btn">Add this farm</button></form></div>@endif</div>
@endsection
