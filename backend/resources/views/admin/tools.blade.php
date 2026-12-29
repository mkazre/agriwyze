@extends('layouts.admin')
@section('title', $tool['name'] ?? 'Calculators')
@section('body')
@if($tool)<p class="muted">{{ $tool['about'] }} <a href="/admin/tools">All calculators</a></p>@include('parts.tool')
@else<div class="stack">@foreach(collect($tools)->groupBy('group', true) as $g => $list)<h2>{{ $g }}</h2><div class="grid g3">@foreach($list as $k => $t)<a class="card tile" href="/admin/tools/{{ $k }}"><span><strong>{{ $t['name'] }}</strong><br><span class="small muted">{{ $t['about'] }}</span></span></a>@endforeach</div>@endforeach</div>@endif
@endsection
