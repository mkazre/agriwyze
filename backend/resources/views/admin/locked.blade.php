@extends('layouts.admin')
@section('title', $title)
@section('body')
<div class="card" style="max-width:640px"><span class="ic">{{ icon('lock', 24) }}</span><h2 style="margin:14px 0 6px">{{ $message }}</h2>
@if($offers->isNotEmpty())<p>It comes with {{ $offers->pluck('name')->join(', ', ' and ') }}.</p>@endif
<div class="row" style="margin-top:14px">@if(app(\App\Support\CurrentFarm::class)->allows('settings') && $state !== 'suspended')<a class="btn" href="/admin/billing">See packages</a>@elseif($state !== 'suspended')<p>Ask the farm owner to change the package.</p>@endif<a class="btn alt" href="/admin/support">Ask our team</a>@if($state !== 'suspended')<a class="btn alt" href="/admin">Back to Today</a>@endif</div></div>
@endsection
