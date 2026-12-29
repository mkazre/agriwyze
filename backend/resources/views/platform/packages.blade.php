@extends('layouts.admin')
@section('title', 'Packages')
@section('actions')<a class="btn" href="/platform/packages/new">{{ icon('plus', 18) }} New package</a>@endsection
@section('body')
<div class="grid g3 plans">@foreach($packages as $p)<div @class(['card plan', 'best' => $p->highlight])><div class="row"><span class="tag {{ $p->public ? 'good' : '' }}">{{ $p->public ? 'On the website' : 'Hidden' }}</span><span class="tag">{{ $p->subscriptions_count }} customers</span></div><h2 style="margin-top:12px">{{ $p->name }}</h2><p class="muted">{{ $p->tagline }}</p><p class="price">{{ money($p->price_month) }} <small>a month, {{ money($p->price_year) }} a year</small></p><p class="small">{{ $p->everything ? 'Everything, also features added later' : count($p->features ?? []).' of '.$all.' features' }}. {{ collect($p->limits ?? [])->reject(fn ($v) => $v === null)->count() }} limits. {{ $p->trial_days }} days free.</p><div class="row" style="margin-top:auto"><a class="btn" href="/platform/packages/{{ $p->id }}">Edit</a><a class="btn alt" href="/platform/packages/new?copy={{ $p->id }}">Copy</a></div></div>@endforeach</div>
@endsection
