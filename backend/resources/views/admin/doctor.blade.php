@extends('layouts.admin')
@section('title', 'Doctor')
@section('body')
<div class="grid g2">
<div class="card"><h2>New scan</h2><form method="post" enctype="multipart/form-data" class="fields">@csrf
<label>What is it?<select name="subject" required><option value="plant">Plant</option><option value="animal" @selected(old('subject') === 'animal')>Animal</option></select></label><label>Crop or species<input name="species" required placeholder="Tomato, broiler, goat" value="{{ old('species') }}"></label>
<label class="wide">Photos (up to 4, 5 MB each)<input type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" capture="environment" multiple required></label>
<p class="wide small muted">Take one photo of the whole plant or animal, then close-ups of the problem in daylight. For leaves, include the underside.</p>
<label class="wide">What have you noticed?<textarea name="symptoms" placeholder="When it started, how many are affected, what changed">{{ old('symptoms') }}</textarea></label>
<label>Which batch or field?<select name="cycle_id">@include('parts.options', ['rows' => $cycles, 'value' => request('cycle')])</select></label><label>Animal<select name="animal_id">@include('parts.options', ['rows' => $animals])</select></label>
<label>Follow-up to<select name="previous_id"><option value="">Not a follow-up</option>@foreach($scans->where('status', 'done') as $s)<option value="{{ $s->id }}" @selected(request('previous') == $s->id)>{{ $s->created_at->format('j M') }}: {{ $s->result['diagnosis'] }}</option>@endforeach</select></label>
<div class="wide"><button class="btn" data-wait="Sending photos">Diagnose</button></div></form>
<p class="small muted">The Doctor helps you act fast. It does not replace a vet or a laboratory. <a href="/admin/information">How your photos are used</a></p></div>
<div class="card"><h2>Recent scans</h2><ul class="list">@forelse($scans as $s)<li><div><a href="/admin/doctor/{{ $s->id }}">{{ $s->result['diagnosis'] ?? ucfirst($s->status) }}</a><div class="small muted">{{ $s->species }}, {{ $s->created_at->format('j M Y H:i') }}</div></div>@if($s->result)<span class="tag {{ ['emergency' => 'critical', 'today' => 'critical', 'this_week' => 'warning', 'monitor' => 'good'][$s->result['urgency']] }}">{{ ['emergency' => 'Emergency', 'today' => 'Act today', 'this_week' => 'This week', 'monitor' => 'Monitor'][$s->result['urgency']] }}</span>@endif</li>@empty<li class="muted">Your scans will appear here.</li>@endforelse</ul></div>
</div>
@endsection
