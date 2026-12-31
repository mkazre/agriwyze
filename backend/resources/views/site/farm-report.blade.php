@extends('layouts.site')
@section('title', 'Farm report')
@section('body')
<main class="wrap stack" style="padding:24px 0 50px">@if(! $r)<h1>This report is not open</h1><p>The farm stopped it, it is older than 60 days, or the address is not right. Ask the farm for a new one.</p>@else<div class="row between"><h1>Farm report</h1><button class="btn alt" onclick="print()">Print</button></div>
@if($whole)<div class="note">{{ icon('check', 16) }} Checked: nothing was changed since {{ $r->created_at->format('j F Y') }}.</div>@else<div class="note bad"><strong>Do not trust this report.</strong> Its figures do not match what was made on {{ $r->created_at->format('j F Y') }}.</div>@endif
@include('parts.farm-report')@endif</main>
@endsection
