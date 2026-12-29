@extends('layouts.admin')
@section('title', 'My enterprises')
@section('body')
<p class="muted">Choose what you farm. Each one opens its own workspace with the right records, targets, calendar and Doctor.@if($place) Your area is {{ $place['name'] }}: {{ lcfirst($place['rain']) }}.@endif</p>
<div class="stack">@foreach($groups as $group => $types)<h2>{{ $group }}</h2><div class="grid g3">@foreach($types as $key => $t)<a class="card tile" href="/admin/enterprises/{{ $key }}"><span class="ic">{{ icon($t['icon'], 24) }}</span><span><strong>{{ $t['name'] }}</strong><br><span class="small muted">{{ ($counts[$key] ?? 0) ? $counts[$key].' running' : 'Not started' }}</span>@if($suits[$key])<br><span class="tag {{ $suits[$key] === 'good' ? 'good' : 'warning' }}">{{ $suits[$key] === 'good' ? 'Suits your area' : 'Risky in your area' }}</span>@endif</span></a>@endforeach</div>@endforeach</div>
@endsection
