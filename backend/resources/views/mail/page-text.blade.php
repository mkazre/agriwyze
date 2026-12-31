@php($set = \App\Models\PlatformSetting::site())
{!! $title !!}{!! $name ? ' - '.$name : '' !!}

@if($code){!! $code !!}

@endif
@foreach($lines as $l){!! $l !!}

@endforeach
@foreach($blocks as $b){!! mb_strtoupper($b['title']) !!}
@if($b['type'] === 'note'){!! $b['text'] !!}
@elseif($b['type'] === 'stats')@foreach($b['cells'] as $x)- {!! $x['label'].': '.$x['value'].(empty($x['note']) ? '' : ' ('.$x['note'].')') !!}
@endforeach
@else
@foreach($b['rows'] as $r)- {!! trim(($r['at'] ?? '').' '.$r['title'].(empty($r['tag']) ? '' : ' ['.$r['tag'].']').(empty($r['text']) ? '' : '. '.$r['text'])) !!}
@endforeach
@endif

@endforeach
@if($link){!! $button !!}: {!! $link !!}

@endif
--
{!! implode("\n", array_filter([$set['company'] ?: config('farm.brand'), $set['address'], $set['phone'], $set['email']])) !!}
@if($why)

{!! $why !!}
Choose your emails: {!! $choose !!}
Stop this one: {!! $stop !!}
@endif
