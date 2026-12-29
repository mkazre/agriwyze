@extends('layouts.admin')
@section('title', 'Farm builder')
@section('body')
<div class="stack"><p class="muted" style="margin:0">Say how many animals or hectares you want. You get a drawing to scale, every material with its cost, and the steps. Then build it yourself, or ask us to.</p>
@if($designs->isNotEmpty())<div class="card"><h2>Your plans</h2><ul class="list">@foreach($designs as $d)<li><div class="grow"><a href="/admin/designs/{{ $d->id }}"><strong>{{ $d->name }}</strong></a><div class="small muted">{{ $d->created_at->format('j M Y') }}, about {{ money($d->estimate) }}</div></div><span class="tag {{ ['quoted' => 'warning', 'built' => 'good', 'accepted' => 'good', 'building' => 'good'][$d->status] ?? '' }}">{{ \App\Models\Design::STATUS[$d->status] }}</span></li>@endforeach</ul></div>@endif
@if($mine)<div><h2>For what you farm</h2><div class="grid g3">@foreach($mine as $k)@continue(! ($t = config("enterprises.types.{$k}")))<a class="card tile" href="/admin/builder/{{ $k }}"><span class="ic">{{ icon($t['icon'], 24) }}</span><span><strong>{{ $t['name'] }}</strong><br><span class="small muted">Design it</span></span></a>@endforeach</div></div>@endif
@include('parts.build-types', ['base' => '/admin/builder'])</div>
@endsection
