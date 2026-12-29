@extends('layouts.site')
@section('title', 'Pay')
@section('body')
<main class="auth" style="max-width:520px"><div class="card"><h1>{{ $c->status === 'paid' ? 'Thank you' : 'Pay '.money($c->amount) }}</h1>@include('parts.messages')<p>{{ $c->description }}<br><span class="small muted">Reference {{ $c->reference }}{{ $c->tax > 0 ? ', includes '.money($c->tax).' tax' : '' }}</span></p>
@if($c->status === 'paid')<p class="note">{{ icon('check') }} We have received {{ money($c->amount) }}.</p>
@elseif($c->status === 'review')<p class="note">Thank you. We check your payment by hand and email you when it is in.</p>
@elseif($c->status !== 'pending')<p class="note warn">This payment was {{ $c->status }}. Start again if you still need it.</p>
@else @php($url = request()->fullUrl())
@if($paynow)<form method="post" action="{{ $url }}">@csrf<input type="hidden" name="way" value="paynow"><button class="btn" style="width:100%">Pay with EcoCash, OneMoney or card</button></form><p class="small muted">Payment is handled by Paynow, then you come back here.</p>@endif
@if($details)<h2 style="margin-top:18px">{{ $paynow ? 'Or pay' : 'Pay' }} by bank or mobile money</h2><pre>{{ $details }}</pre><p class="small">Use {{ $c->reference }} as the reference.</p><form method="post" action="{{ $url }}" class="fields">@csrf<input type="hidden" name="way" value="manual"><label class="wide">Reference or confirmation code you got<input name="payer_reference" required maxlength="120"></label><button class="btn {{ $paynow ? 'alt' : '' }}">I have paid</button></form>@endif
@if(! $paynow && ! $details)<p class="note warn">Payments are not open yet. Please try again later.</p>@endif
@if($test)<form method="post" action="{{ $url }}" style="margin-top:18px">@csrf<input type="hidden" name="way" value="test"><button class="btn gold">Test: pretend it is paid</button><p class="small muted">Only on your own computer. This button does not exist online.</p></form>@endif @endif
@if($back)<p><a href="{{ $back }}">Back to my farm</a></p>@endif</div></main>
@endsection
