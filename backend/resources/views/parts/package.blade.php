{{-- $p package; the slot below it is the button. What is listed comes from the package itself, so it is always true. --}}
@php
    $lim = $p->limits ?? []; $say = fn ($k, $one, $many) => ! array_key_exists($k, $lim) && ! $p->everything || ($lim[$k] ?? null) === 0 ? null : (($lim[$k] ?? null) === null ? "No limit on {$many}" : number_format($lim[$k]).' '.($lim[$k] == 1 ? $one : $many));
    $rows = array_filter([
        $p->includes('batches') ? $say('batches', 'batch at a time', 'batches at a time') : null, $say('users', 'person', 'people'),
        $p->includes('doctor') ? $say('scans', 'Doctor scan a month', 'Doctor scans a month') : null, $p->includes('help.chat') ? 'Ask Agriwyze AI' : null, $p->includes('feeding.plan') ? 'Feeding plans with reminders' : null,
        $p->includes('mobile') ? 'Phone app, works without signal' : null, $p->includes('sales') ? 'Invoices and full accounts' : ($p->includes('finance.cash') ? 'Money in and out' : null), $p->includes('forecast') ? 'Cash forecast' : null, $p->includes('devices') ? 'Sensors and Bluetooth devices' : null,
        $p->includes('store') ? (($lim['store_discount'] ?? 0) > 0 ? "{$lim['store_discount']}% off in the store" : 'Online store') : null,
    ]);
@endphp
<h2>{{ $p->name }}</h2><p class="muted" style="margin:4px 0 0">{{ $p->tagline }}</p>
<p class="price">{{ $p->price_month > 0 ? '$'.(float) $p->price_month : 'Free' }}@if($p->price_month > 0) <small>a month{{ $p->price_year > 0 ? ', or $'.(float) $p->price_year.' a year' : '' }}</small>@endif</p>
<ul>@foreach($rows as $r)<li>{{ icon('check', 17) }}<span>{{ $r }}</span></li>@endforeach</ul>
