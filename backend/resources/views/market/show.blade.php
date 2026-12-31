@extends('layouts.buyer')
@section('title', $l->title)
@section('description', Str::limit(strip_tags($l->body ?: $l->title.' from '.$l->farm->name), 150))
@if($l->photos)@section('image', \App\Support\Instance::central("/market/photo/{$l->id}/0"))@endif
@section('actions')@auth @unless($own)<form method="post" action="/market/{{ $l->id }}/save">@csrf<button class="btn alt">{{ icon('star', 18) }} {{ $saved ? 'Saved' : 'Save' }}</button></form>@else<a class="btn alt" href="/admin/market/{{ $l->id }}">Change it</a>@endunless @endauth @endsection
@section('body')
@php($d = $l->def())
<div class="cols"><div class="stack">
@if(! $open)<div class="note warn">Not for sale at the moment: {{ lcfirst($l::STATUS[$l->status]) }}.</div>@endif
<div class="card">@if($l->photos)<div class="photos shots">@foreach($l->photos as $n => $p)<a href="/market/photo/{{ $l->id }}/{{ $n }}"><img src="/market/photo/{{ $l->id }}/{{ $n }}" alt="Photo {{ $n + 1 }} of {{ $l->title }}" @if($n) loading="lazy" @endif></a>@endforeach</div>@else<div class="row"><span class="ic big">{{ icon($d['icon'], 34) }}</span><span class="muted">The farm has not added photos. Ask for some before you pay.</span></div>@endif
<div class="row" style="margin-top:14px"><span class="tag">{{ $d['name'] }}</span>@if($l->ahead())<span class="tag warning">Ready from {{ $l->ready_on->format('j F Y') }}</span>@else<span class="tag good">Ready now</span>@endif @if($l->offers)<span class="tag">Open to offers</span>@endif</div>
@if($l->body)<pre style="margin-top:12px">{{ $l->body }}</pre>@endif</div>
@if($wait)<div class="note warn"><strong>Medicine was given.</strong> {{ $d['group'] === 'animals' ? 'Do not slaughter' : 'Do not eat' }} before {{ $wait->format('j F Y') }}.</div>@endif
@if($proof)<div class="card"><h2>{{ icon('check') }} From the farm's own records</h2><div class="grid g4">@foreach($proof as [$ic, $name2, $val])<div class="stat"><span>{{ $name2 }}</span><b class="fact">{{ $val }}</b></div>@endforeach</div><p class="small muted">Written down by the farm day by day. {{ config('farm.brand') }} has not visited the farm.</p></div>@endif
@if(! empty($d['permit']))<div class="card"><h2>Moving animals</h2><p>Cattle, goats, sheep and pigs often need papers before they may travel. Ask your veterinary office which permit you need, and ask the farm for proof that the animals are theirs.</p></div>@endif
@if($reviews->isNotEmpty())<div class="card"><h2>What buyers say about {{ $l->farm->name }}</h2>@include('parts.reviews')</div>@endif
</div>
<div class="stack">
<div class="card"><p class="price" style="margin:0"><b class="lead">{{ money($l->price) }}</b> a {{ $l->unit }}</p><ul class="list"><li><span>Left</span><strong>{{ units($l->quantity, $l->unit) }}</strong></li>@if($l->minimum > 1)<li><span>Smallest order</span><strong>{{ units($l->minimum, $l->unit) }}</strong></li>@endif
<li><span>How you get it</span><strong>{{ ucfirst(implode(' or ', array_filter([$l->pickup ? 'fetch it' : null, $l->delivery ? 'delivered'.($l->delivery_fee > 0 ? ' for '.money($l->delivery_fee) : ' free') : null]))) }}</strong></li>@if($l->delivery && $l->delivery_area)<li><span>Delivers to</span><strong>{{ $l->delivery_area }}</strong></li>@endif @if($l->deposit)<li><span>Pay ahead</span><strong>{{ $l->deposit }}%</strong></li>@endif</ul>
<a class="who" href="/market/farm/{{ $l->farm_id }}"><span class="ic sm">{{ icon('home') }}</span><span><strong>{{ $l->farm->name }}</strong><br><span class="small muted">{{ $l->place }}{{ $km ? ", about $km km away" : '' }}</span></span></a>
<div class="row" style="margin-top:10px">@if($name['stars'])@include('parts.stars', ['n' => $name['stars']])<span class="small muted">{{ $name['n'] }} {{ Str::plural('rating', $name['n']) }}</span>@else<span class="tag">No ratings yet</span>@endif @if($name['sold'])<span class="small muted">{{ $name['sold'] }} sold here</span>@endif</div></div>
@if($mine)<div class="card"><h2>You have an order here</h2><p>{{ units($mine->quantity, $l->unit) }}, {{ lcfirst($mine::STATUS[$mine->status]) }}.</p><a class="btn" href="/buyer/orders/{{ $mine->id }}">Open my order</a></div>@endif
@if($open && ! $own && $u && (! $mine || $mine->status !== 'asked'))<div class="card"><h2>{{ $l->ahead() ? 'Order ahead' : 'Order' }}</h2><form method="post" action="/market/{{ $l->id }}/order" class="stack">@csrf
<div class="fields"><label>How many ({{ $l->unit }})<input type="number" name="quantity" required min="0.01" step="0.01" max="{{ $l->quantity }}" value="{{ old('quantity', min($l->minimum, $l->quantity)) }}"></label>
@if($l->offers)<label>Your price a {{ $l->unit }}<input type="number" name="price" min="0.01" step="0.01" max="{{ $l->price }}" value="{{ old('price', $l->price) }}"></label>@endif
<label>How you get it<select name="way">@if($l->pickup)<option value="pickup" @selected(old('way') === 'pickup')>I fetch it</option>@endif @if($l->delivery)<option value="delivery" @selected(old('way') === 'delivery')>Bring it to me{{ $l->delivery_fee > 0 ? ' ('.money($l->delivery_fee).')' : '' }}</option>@endif</select></label>
<label>On which day<input type="date" name="wanted_on" min="{{ ($l->ahead() ? $l->ready_on : today())->toDateString() }}" value="{{ old('wanted_on') }}"></label></div>
@if($l->delivery)<label>Where to bring it<input name="address" maxlength="300" value="{{ old('address', $buyer?->address) }}"></label>@endif
<div class="fields"><label>Your name<input name="name" required maxlength="120" autocomplete="name" value="{{ old('name', $last?->name ?? $u->name) }}"></label><label>Your phone<input name="phone" type="tel" required maxlength="40" autocomplete="tel" value="{{ old('phone', $last?->phone ?? $u->phone) }}"></label></div>
<label>Anything to add<textarea name="note" maxlength="1000">{{ old('note') }}</textarea></label>
<button class="btn">Send to the farm</button><p class="small muted">The farm answers within {{ \App\Services\Market::DAYS }} days. You pay nothing now. The farm sees your phone number only after you both agree.</p></form></div>
@elseif($open && ! $u)<div class="card"><h2>Want this?</h2><p>Make a free buyer account to order or to ask the farm.</p><div class="row"><a class="btn" href="/market/join?to={{ urlencode($l->path()) }}">Make an account</a><a class="btn alt" href="/market/{{ $l->id }}/in">Sign in</a></div></div>@endif
@if($open && ! $own && $u)<div class="card"><h2>Ask the farm</h2><form method="post" action="/market/{{ $l->id }}/ask" class="stack">@csrf<label>Your question<textarea name="body" required maxlength="2000" placeholder="Can I see more photos? What do they weigh?"></textarea></label><button class="btn alt">{{ icon('chat', 18) }} Send</button></form></div>
<details class="card fold"><summary>Something is wrong with this</summary><form method="post" action="/market/{{ $l->id }}/report" class="stack">@csrf<label>What is wrong?<textarea name="reason" required maxlength="600"></textarea></label><button class="btn sm red">Tell your team</button></form></details>@endif
</div></div>
@if($more->isNotEmpty())<section style="margin-top:26px"><h2>More {{ strtolower($d['name']) }}</h2><div class="grid g4 products" style="margin-top:12px">@foreach($more as $l)@include('parts.listing')@endforeach</div></section>@endif
@endsection
