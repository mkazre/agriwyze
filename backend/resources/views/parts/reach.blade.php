{{-- $set, $size: every way to reach us that has been filled in under Settings --}}
@if($set['phone'])<li>{{ icon('phone', $size) }}<span><small>Phone</small><a href="tel:{{ preg_replace('/[^\d+]/', '', $set['phone']) }}">{{ $set['phone'] }}</a></span></li>@endif
@if($set['whatsapp'])<li>{{ icon('chat', $size) }}<span><small>WhatsApp</small><a href="whatsapp://send?phone={{ preg_replace('/\D/', '', $set['whatsapp']) }}">{{ $set['whatsapp'] }}</a></span></li>@endif
@if($set['email'])<li>{{ icon('mail', $size) }}<span><small>Email</small><a href="mailto:{{ $set['email'] }}">{{ $set['email'] }}</a></span></li>@endif
@if($set['address'])<li>{{ icon('flag', $size) }}<span><small>Address</small>{!! nl2br(e($set['address'])) !!}</span></li>@endif
@if($set['hours'])<li>{{ icon('clock', $size) }}<span><small>Open</small>{!! nl2br(e($set['hours'])) !!}</span></li>@endif
@if(! array_filter([$set['phone'], $set['whatsapp'], $set['email'], $set['address']]))<li>{{ icon('mail', $size) }}<span><a href="{{ \App\Support\Instance::central('/contact') }}">Send us a message</a></span></li>@endif
