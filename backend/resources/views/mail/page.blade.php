@php
    $set = \App\Models\PlatformSetting::site();
    $home = \App\Support\Instance::central('/');
    $tones = ['bad' => ['#fbe4e2', '#b3261e'], 'warn' => ['#fff1e8', '#9a3412'], 'good' => ['#e3f5e8', '#0b6b45']];
    $font = "font-family:Manrope,'Segoe UI',Helvetica,Arial,sans-serif;";
@endphp
<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="color-scheme" content="light"><meta name="supported-color-schemes" content="light"><title>{{ $title }}</title>
<style>@media(max-width:480px){.pad{padding-left:20px!important;padding-right:20px!important}.cell{display:block!important;width:100%!important}.big{width:100%!important}}</style></head>
<body style="margin:0;padding:0;background:#f6f8f7">
<div style="display:none;max-height:0;overflow:hidden;opacity:0">{{ \Illuminate\Support\Str::limit($preview, 120) }}</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f6f8f7"><tr><td align="center" style="padding:24px 10px">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;{{ $font }}font-size:16px;line-height:1.55;color:#0e1a14">
<tr><td class="pad" style="background:#0b6b45;border-radius:18px 18px 0 0;padding:24px 32px"><table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>
<td><a href="{{ $home }}" style="color:#ffffff;text-decoration:none;font-size:22px;font-weight:800"><img src="{{ $message->embed(resource_path('mail/logo.png')) }}" width="150" height="29" alt="{{ config('farm.brand') }}" style="display:block;border:0;color:#ffffff;font-size:22px;font-weight:800"></a></td>
@if($name)<td align="right" style="color:#c8f169;font-size:14px;font-weight:700">{{ $name }}</td>@endif
</tr></table></td></tr>
<tr><td style="background:#c8f169;height:5px;font-size:0;line-height:0">&nbsp;</td></tr>
<tr><td class="pad" style="background:#ffffff;padding:30px 32px 34px;border-left:1px solid #e2e8e4;border-right:1px solid #e2e8e4">
<h1 style="margin:0 0 10px;font-size:25px;line-height:1.2;font-weight:800;letter-spacing:-.3px;color:#0e1a14">{{ $title }}</h1>
@if($code)<p style="font-size:36px;font-weight:800;letter-spacing:9px;margin:18px 0;padding:18px 10px;background:#eaf4ee;border-radius:14px;text-align:center;color:#074a30">{{ $code }}</p>@endif
@foreach($lines as $l)<p style="margin:0 0 12px;color:#33433a">{!! nl2br(e($l)) !!}</p>@endforeach
@foreach($blocks as $b)
@if($b['type'] === 'note')@php($c = $tones[$b['tone'] ?? 'good'])<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:18px 0 0"><tr><td style="background:{{ $c[0] }};border-radius:14px;padding:15px 18px"><strong style="color:{{ $c[1] }}">{{ $b['title'] }}</strong><br>{{ $b['text'] }}</td></tr></table>
@else<h2 style="margin:26px 0 6px;font-size:17px;font-weight:800;color:#0e1a14">{{ $b['title'] }}</h2>
@if($b['type'] === 'stats')<table role="presentation" width="100%" cellpadding="0" cellspacing="0">@foreach(array_chunk($b['cells'], 2) as $pair)<tr>@foreach($pair as $x)<td class="cell" width="50%" valign="top" style="padding:5px"><div style="background:#f6f8f7;border-radius:14px;padding:13px 16px"><span style="font-size:13px;color:#4e5d55;font-weight:600">{{ $x['label'] }}</span><br><strong style="font-size:22px;letter-spacing:-.3px">{{ $x['value'] }}</strong>@if(! empty($x['note']))<br><span style="font-size:13px;font-weight:600;color:{{ $tones[$x['tone'] ?? ''][1] ?? '#4e5d55' }}">{{ $x['note'] }}</span>@endif</div></td>@endforeach @if(count($pair) === 1)<td class="cell" width="50%"></td>@endif</tr>@endforeach</table>@if(! empty($b['note']))<p style="margin:6px 5px 0;font-size:13px;color:#4e5d55">{{ $b['note'] }}</p>@endif
@else<table role="presentation" width="100%" cellpadding="0" cellspacing="0">@foreach($b['rows'] as $r)<tr>@if(! empty($r['at']))<td valign="top" width="{{ strlen($r['at']) > 5 ? 84 : 58 }}" style="padding:11px 10px 11px 0;border-bottom:1px solid #e2e8e4;color:#0b6b45;font-weight:800;white-space:nowrap">{{ $r['at'] }}</td>@endif<td valign="top" style="padding:11px 0;border-bottom:1px solid #e2e8e4"><strong>{{ $r['title'] }}</strong>@if(! empty($r['tag']))@php($c = $tones[$r['tone'] ?? 'warn'] ?? $tones['warn']) <span style="background:{{ $c[0] }};color:{{ $c[1] }};border-radius:99px;padding:2px 9px;font-size:12px;font-weight:700;white-space:nowrap">{{ $r['tag'] }}</span>@endif @if(! empty($r['text']))<br><span style="font-size:14px;color:#4e5d55">{{ $r['text'] }}</span>@endif</td></tr>@endforeach</table>@if(! empty($b['more']))<p style="margin:8px 0 0;font-size:14px;color:#4e5d55">{{ $b['more'] }}</p>@endif
@endif @endif
@endforeach
@if($link)<table role="presentation" cellpadding="0" cellspacing="0" style="margin-top:28px"><tr><td style="background:#0b6b45;border-radius:12px"><a href="{{ $link }}" style="display:inline-block;padding:14px 26px;color:#ffffff;text-decoration:none;font-weight:800">{{ $button }}</a></td></tr></table>@endif
</td></tr>
<tr><td class="pad" style="background:#0e1a14;border-radius:0 0 18px 18px;padding:26px 32px;color:#c3d2ca;font-size:13px;line-height:1.6">
<strong style="color:#ffffff;font-size:15px">{{ $set['company'] ?: config('farm.brand') }}</strong><br>
@if($set['address']){{ str_replace(["\r\n", "\n"], ', ', $set['address']) }}<br>@endif
@if($set['phone'])Phone {{ $set['phone'] }}<br>@endif @if($set['whatsapp'])WhatsApp {{ $set['whatsapp'] }}<br>@endif
@if($set['email'])<a href="mailto:{{ $set['email'] }}" style="color:#c8f169">{{ $set['email'] }}</a><br>@endif
<p style="margin:14px 0 0"><a href="{{ $home }}" style="color:#ffffff">Website</a> &nbsp;·&nbsp; <a href="{{ \App\Support\Instance::central('/contact') }}" style="color:#ffffff">Contact us</a> &nbsp;·&nbsp; <a href="{{ \App\Support\Instance::central('/login') }}" style="color:#ffffff">Sign in</a></p>
@if($why)<p style="margin:14px 0 0;border-top:1px solid #2a3d32;padding-top:14px">{{ $why }} <a href="{{ $choose }}" style="color:#c8f169">Choose your emails and times</a>, or <a href="{{ $stop }}" style="color:#c8f169">stop this one</a>.</p>@endif
<p style="margin:14px 0 0;color:#8fa398">© {{ now()->year }} {{ $set['company'] ?: config('farm.brand') }}.</p>
</td></tr></table>
</td></tr></table></body></html>
