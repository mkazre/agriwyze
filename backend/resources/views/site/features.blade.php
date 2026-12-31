@extends('layouts.site')
@section('title', 'Features')
@section('body')
<main class="wrap" style="padding-bottom:50px"><h1 style="margin:26px 0 6px">{{ $features->flatten(1)->where('ready', true)->count() }} features built around farm profit</h1><p class="muted">"Ready" works today. "Planned" is designed but not built yet.</p>
@foreach($features as $surface => $list)<h2 style="margin:28px 0 10px">{{ $surface }}</h2><div class="grid g3">@foreach($list as $f)<div class="card"><div class="row" style="justify-content:space-between"><h3>{{ $f['name'] }}</h3><span class="tag {{ $f['ready'] ? 'good' : '' }}">{{ $f['ready'] ? 'Ready' : 'Planned' }}</span></div><p class="small muted">{{ $f['about'] }}</p></div>@endforeach</div>@endforeach</main>
@endsection
