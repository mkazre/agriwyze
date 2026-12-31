@extends('layouts.admin')
@section('title', 'Check it')
@section('body')
<div class="stack">@if($s->words)<div class="card"><span class="small muted">You said</span><p class="lead">{{ $s->words }}</p></div>@endif
@if($s->busy())<div class="card" role="status"><h2>One moment</h2><p>We are writing it down. The page refreshes by itself.</p></div><meta http-equiv="refresh" content="4">
@elseif($s->status === 'failed')<div class="note bad">{{ $s->error }}</div><a class="btn" href="/admin/say">Try again</a>
@elseif($s->status === 'dropped')<div class="card empty">This was not saved.</div>
@elseif($s->status === 'saved')<div class="card"><h2>Saved</h2><ul class="list">@foreach($s->items as $i)<li>{{ \App\Services\Dictation::line($i) }}</li>@endforeach</ul></div>
@else
@if($s->answer)<div class="note warn">{{ $s->answer }}</div>@endif
@if($s->items)<form method="post" class="stack">@csrf
@foreach($s->items as $n => $i)@php($v = fn ($k) => old("items.$n.$k", $i[$k] ?? ''))<div class="card"><label class="opt"><input type="checkbox" name="items[{{ $n }}][use]" value="1" checked> <strong>{{ $kinds[$i['kind']][0] }}</strong></label>@if($ask = \App\Services\Dictation::missing($i))<p class="note warn">{{ $ask }}</p>@endif
<div class="fields">@if($i['kind'] === 'done')<p class="wide">{{ $i['title'] }}</p>@elseif(isset($i['title']))<label class="wide">What<input name="items[{{ $n }}][title]" required maxlength="200" value="{{ $v('title') }}"></label>@endif
@if(array_key_exists('memo', $i))<label>Amount<input type="number" step="0.01" min="0" name="items[{{ $n }}][amount]" required value="{{ $v('amount') }}"></label><label>What for<select name="items[{{ $n }}][account_id]" required>@include('parts.options', ['rows' => $accounts->where('type', $i['kind'] === 'money_in' ? 'income' : 'expense'), 'blank' => 'Choose', 'value' => $v('account_id')])</select></label><label>Paid with<select name="items[{{ $n }}][cash_id]">@foreach($accounts->where('group', 'cash') as $a)<option value="{{ $a->id }}" @selected((int) $v('cash_id') === $a->id)>{{ $a->name }}</option>@endforeach</select></label><label>Details<input name="items[{{ $n }}][memo]" required maxlength="200" value="{{ $v('memo') }}"></label>@endif
@foreach($values as $k => [$label, $unit, $whole])@if(array_key_exists($k, $i))<label>{{ $label }}{{ $unit ? " ($unit)" : '' }}<input type="number" step="{{ $whole ? 1 : 'any' }}" min="0" name="items[{{ $n }}][{{ $k }}]" value="{{ $v($k) }}"></label>@endif @endforeach
@if($i['kind'] === 'harvest')<label>Kilograms<input type="number" step="any" min="0" name="items[{{ $n }}][quantity_kg]" required value="{{ $v('quantity_kg') }}"></label><label>Lost (kg)<input type="number" step="any" min="0" name="items[{{ $n }}][loss_kg]" value="{{ $v('loss_kg') }}"></label>@endif
@if(isset($i['time']))<label>At<input type="time" name="items[{{ $n }}][time]" required value="{{ $v('time') }}"></label><label>How often<select name="items[{{ $n }}][repeat]">@foreach(['once' => 'Once', 'daily' => 'Every day', 'weekly' => 'Every week', 'monthly' => 'Every month', 'yearly' => 'Every year'] as $k => $t)<option value="{{ $k }}" @selected($v('repeat') === $k)>{{ $t }}</option>@endforeach</select></label>@endif
<label>Day<input type="date" name="items[{{ $n }}][date]" required value="{{ $v('date') }}"></label>
@if(array_key_exists('cycle_id', $i))<label>Batch or field<select name="items[{{ $n }}][cycle_id]" @required(in_array($i['kind'], ['record', 'harvest']))>@include('parts.options', ['rows' => $cycles, 'blank' => in_array($i['kind'], ['record', 'harvest']) ? 'Choose' : 'General farm', 'value' => $v('cycle_id')])</select></label>@endif
@if($i['kind'] === 'record')<label>If this day has numbers already<select name="items[{{ $n }}][more]"><option value="0" @selected(! $v('more'))>Put these in their place</option><option value="1" @selected($v('more'))>Add these to them</option></select></label>@endif</div></div>@endforeach
<button class="btn" data-wait="Saving">Save</button></form>@endif
<form method="post" action="/admin/say/{{ $s->id }}/drop">@csrf<button class="btn alt">Do not save</button></form>
@endif</div>
@endsection
