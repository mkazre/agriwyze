@extends($layout)
@section('title', $p['name'])
@section('body')
<div class="stack lesson {{ $site ? 'wrap' : '' }}" @if($site) style="padding-top:26px;padding-bottom:50px" @endif><p class="small"><a href="{{ $base }}">How to use {{ config('farm.brand') }}</a> / <a href="{{ $base }}#{{ $m['part'] }}">{{ $m['of']['name'] }}</a></p>@if($site)<h1>{{ $p['name'] }}</h1>@endif
@include('parts.art', ['name' => 'guide-'.$m['part'], 'class' => 'art top', 'load' => 'eager'])<p class="lead">{{ $p['about'] }}</p>@foreach($p['intro'] as $t)<p>{{ $t }}</p>@endforeach
<div class="card"><h2>Step by step</h2><ol class="howto">@foreach($p['steps'] as $t)<li>{{ $t }}</li>@endforeach</ol>@if($open && ! $site)<a class="btn" href="{{ $p['url'] }}">Open it now</a>@elseif(! $site)<p class="small muted">This tool is not in your menu. Choose to see more under <a href="/admin/start">Getting started</a>, or look at your <a href="/admin/billing">package</a>.</p>@elseif($p['url'] === '/market')<a class="btn" href="/market">Open the market</a>@else<a class="btn" href="/register">Try it on my farm</a>@endif</div>
@foreach($p['tips'] as $t)<div class="note"><strong>Good to know.</strong> {{ $t }}</div>@endforeach
@if($p['asked'])<div class="card"><h2>People also ask</h2>@foreach($p['asked'] as [$q, $a])<h3>{{ $q }}</h3><p>{{ $a }}</p>@endforeach</div>@endif
<div class="row between">@if($before)<a class="btn alt" href="{{ $base }}/{{ $before }}">Back: {{ \App\Support\Manual::find($before)['page']['name'] }}</a>@else<span></span>@endif @if($next)<a class="btn alt" href="{{ $base }}/{{ $next }}">Next: {{ \App\Support\Manual::find($next)['page']['name'] }}</a>@endif</div>
@unless($site)<p class="small muted">Still stuck? <a href="/admin/support">Send a help ticket</a>, and a person answers.</p>@endunless</div>
@endsection
