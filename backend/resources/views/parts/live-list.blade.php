@php($fold = $b['fold'] ?? false)
<{{ $fold ? 'details' : 'div' }} class="card">@if($fold)<summary><strong>{{ $b['title'] }}</strong></summary>@else<h2>{{ icon($b['icon'], 20) }} {{ $b['title'] }}</h2>@endif
<ul class="list">@foreach($b['rows'] as $r)<li><div class="grow"><strong>{{ $r['title'] }}</strong><div class="small muted">{{ $r['text'] }}</div></div><span class="tag {{ $r['level'] }}">{{ $r['value'] }}</span></li>@endforeach</ul></{{ $fold ? 'details' : 'div' }}>
