@extends($layout)
@section('title', 'How to use '.config('farm.brand'))
@section('body')
<div class="stack {{ $layout === 'layouts.site' ? 'wrap' : '' }}" @if($layout === 'layouts.site') style="padding-top:26px;padding-bottom:50px" @endif>@if($layout === 'layouts.site')<h1>How to use {{ config('farm.brand') }}</h1>@endif
@include('parts.art', ['name' => 'guide-hero', 'class' => 'art top', 'load' => 'eager', 'alt' => 'Farmers with a phone, animals and crops'])
<form method="get" class="card fields"><label>What do you want to do?<input type="search" name="q" value="{{ $q }}" maxlength="60" placeholder="Scan a receipt, add a worker, sell goats"></label><button class="btn">{{ icon('search', 18) }} Search</button></form>
@if($found !== null)<h2>{{ count($found) ? 'We found '.count($found) : 'Nothing found' }} for "{{ $q }}"</h2><div class="grid g3">@forelse($found as $k => $p)<div class="card go"><h3><a href="{{ $base }}/{{ $k }}">{{ $p['name'] }}</a></h3><p>{{ $p['about'] }}</p></div>@empty<div class="card"><p>Try one word, such as "money".@if($base === '/admin/guide') Or ask our team.@endif</p>@if($base === '/admin/guide')<a class="btn alt" href="/admin/support">Send a help ticket</a>@endif</div>@endforelse</div>
@else
@foreach($all as $k => $part)<section class="card guide" id="{{ $k }}">@include('parts.art', ['name' => "guide-$k"])<h2>{{ icon($part['icon'], 22) }} {{ $part['name'] }}</h2><p class="muted">{{ $part['about'] }}</p><div class="grid g3">@foreach($part['pages'] as $n => $p)<div class="card go"><h3><a href="{{ $base }}/{{ $n }}">{{ $p['name'] }}</a></h3><p class="small">{{ $p['about'] }}</p></div>@endforeach</div></section>@endforeach @endif</div>
@endsection
