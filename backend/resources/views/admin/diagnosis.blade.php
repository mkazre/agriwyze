@extends('layouts.admin')
@section('title', $d->result['diagnosis'] ?? 'Doctor scan')
@section('actions')@if($d->result)<a class="btn" href="/admin/doctor?previous={{ $d->id }}&cycle={{ $d->cycle_id }}">Follow-up scan</a>@endif @endsection
@section('body')
<div class="stack">
<div class="photos">@foreach($d->images as $i => $_)<img src="/admin/doctor/{{ $d->id }}/photo/{{ $i }}" alt="Scan photo {{ $i + 1 }} of {{ $d->species }}">@endforeach</div>
@if(in_array($d->status, ['queued', 'running']))<div class="card" role="status"><h2>Examining your photos</h2><p>This usually takes under two minutes. The page refreshes by itself.</p></div><meta http-equiv="refresh" content="5">
@elseif($d->status === 'failed')<div class="note bad">{{ $d->error }}</div><form method="post" action="/admin/doctor/{{ $d->id }}/retry">@csrf<button class="btn">Try again</button></form>
@else @php($r = $d->result)
@if($r['notifiable'])<div class="note bad"><strong>This may be a disease you must report by law.</strong> Do not move, sell or slaughter. Isolate, and call the state veterinary or plant health office now.</div>@endif
@if($r['image_quality'] === 'retake')<div class="note warn"><strong>Better photos needed.</strong> {{ $r['retake_advice'] }}</div>@endif
<div class="grid g4"><div class="card stat"><span>Confidence</span><b>{{ $r['confidence'] }}%</b></div><div class="card stat"><span>Severity</span><b>{{ ucfirst($r['severity']) }}</b></div><div class="card stat"><span>Urgency</span><b>{{ ucfirst(str_replace('_', ' ', $r['urgency'])) }}</b></div><div class="card stat"><span>Spreads to others</span><b>{{ $r['contagious'] ? 'Yes' : 'No' }}</b></div></div>
<div class="grid g2">
<div class="card"><h2>What the Doctor sees</h2><p>{{ $r['explanation'] }}</p><ul>@foreach($r['observed'] as $x)<li>{{ $x }}</li>@endforeach</ul>@if($r['progress'])<p><strong>Since last scan:</strong> {{ $r['progress'] }}</p>@endif<p><strong>To be sure:</strong> {{ $r['confirm_with'] }}</p></div>
<div class="card"><h2>What to do</h2>@foreach(['actions_now' => 'In the next hour', 'actions_today' => 'Today', 'actions_week' => 'This week'] as $k => $h)@if($r[$k])<h3>{{ $h }}</h3><ol>@foreach($r[$k] as $x)<li>{{ $x }}</li>@endforeach</ol>@endif @endforeach @if($r['call_professional'])<p class="tag warning">! Call a vet or agronomist</p>@endif</div>
</div>
@if($r['treatments'])<div class="card"><h2>Treatment options</h2><div class="scroll"><table><tr><th>Option</th><th>Active ingredient</th><th>How</th><th>Withdrawal</th><th>Cost</th><th>Vet needed</th></tr>@foreach($r['treatments'] as $t)<tr><td>{{ $t['name'] }}</td><td>{{ $t['active_ingredient'] }}</td><td>{{ $t['how'] }}</td><td>{{ $t['withdrawal'] }}</td><td>{{ ucfirst($t['relative_cost']) }}</td><td>{{ $t['needs_vet'] ? 'Yes' : 'No' }}</td></tr>@endforeach</table></div><p><a href="/admin/m/treatments/new?cycle_id={{ $d->cycle_id }}&animal_id={{ $d->animal_id }}&reason={{ urlencode($r['diagnosis']) }}">Record what you gave</a>, so withdrawal periods protect your sales.</p></div>@endif
<div class="grid g2"><div class="card"><h2>It could also be</h2><ul class="list">@forelse($r['alternatives'] as $x)<li><div><strong>{{ $x['name'] }}</strong><div class="muted">{{ $x['how_to_tell'] }}</div></div></li>@empty<li class="muted">No close alternatives.</li>@endforelse</ul></div>
<div class="card"><h2>Money, people and prevention</h2>@if($r['money_impact'])<p>{{ $r['money_impact'] }}</p>@endif @if($r['human_risk'])<p><strong>Risk to people:</strong> {{ $r['human_risk'] }}</p>@endif<ul>@foreach($r['prevention'] as $x)<li>{{ $x }}</li>@endforeach</ul>@if($r['questions'])<h3>Answer these in a follow-up scan</h3><ul>@foreach($r['questions'] as $x)<li>{{ $x }}</li>@endforeach</ul>@endif</div></div>
<div class="card"><h2>Human check</h2>@if($d->review_status !== 'unreviewed')<p class="tag good">{{ icon('check', 14) }} {{ ucfirst($d->review_status) }}{{ $d->confirmed_diagnosis ? ': '.$d->confirmed_diagnosis : '' }}</p><p>{{ $d->review_notes }}</p>@else<form method="post" action="/admin/doctor/{{ $d->id }}/review" class="fields">@csrf<label>Vet, agronomist or lab result<select name="review_status"><option value="confirmed">The Doctor was right</option><option value="corrected">It was something else</option></select></label><label>Actual diagnosis<input name="confirmed_diagnosis"></label><label>Notes<input name="review_notes"></label><button class="btn">Save</button></form>@endif</div>
@endif
</div>
@endsection
