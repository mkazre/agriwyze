@extends($layout)
@section('title', 'Messages')
@section('body')
@if($list->isEmpty())<div class="card empty">{{ $side === 'farm' ? 'Questions from buyers will show here.' : 'Ask a farm something, and the answer shows here.' }}</div>
@else<div class="card"><ul class="list">@foreach($list as $c)<li><span><a href="{{ $base }}/{{ $c->id }}"><strong>{{ $side === 'farm' ? $c->buyer->shownName() : $c->farm->name }}</strong></a> <span class="muted">about {{ $c->listing->title }}</span><br><span class="small">{{ Str::limit($c->messages->first()?->body, 90) }}</span></span><span>@if($side === 'farm' ? $c->new_farm : $c->new_buyer)<span class="tag good">New</span>@else<span class="small muted">{{ $c->updated_at->diffForHumans() }}</span>@endif</span></li>@endforeach</ul></div>{{ $list->links('parts.pages') }}@endif
@endsection
