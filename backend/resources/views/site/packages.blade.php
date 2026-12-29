@extends('layouts.site')
@section('title', 'Packages and prices')
@section('body')
<section class="band"><div class="wrap"><h1>Packages for a back yard and for a business</h1><p class="muted">Feeding your own family? Start small. Farming for a living? Get the full set of tools. Every package starts free, with no card.</p>
<div class="grid g3 plans" style="margin-top:26px">@foreach($packages as $p)<div @class(['card plan', 'best' => $p->highlight])>@if($p->highlight)<span class="tag good" style="align-self:flex-start">Our suggestion</span>@endif @include('parts.package')<a class="btn {{ $p->highlight ? '' : 'alt' }}" href="/register?package={{ $p->slug }}">{{ $p->trial_days ? "Try {$p->trial_days} days free" : 'Start' }}</a></div>@endforeach</div>
<details class="card" style="margin-top:26px"><summary>Compare every feature</summary><div class="scroll"><table><tr><th>Feature</th>@foreach($packages as $p)<th>{{ $p->name }}</th>@endforeach</tr>@foreach($groups as $g => $list)<tr><td colspan="{{ $packages->count() + 1 }}"><strong>{{ $g }}</strong></td></tr>@foreach($list as $k => $t)<tr><td>{{ $t }}</td>@foreach($packages as $p)<td>@if($p->includes($k)){{ icon('check', 18) }}<span class="sr">Yes</span>@else<span class="muted">-</span>@endif</td>@endforeach</tr>@endforeach @endforeach</table></div></details></div></section>
@endsection
