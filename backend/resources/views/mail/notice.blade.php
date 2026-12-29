<div style="background:#f6f8f7;padding:28px 12px;font:16px/1.55 Arial,sans-serif;color:#0e1a14"><div style="max-width:520px;margin:auto;background:#fff;border:1px solid #e2e8e4;border-radius:16px;padding:28px">
<p style="margin:0 0 14px;color:#0b6b45;font-weight:bold">{{ config('farm.brand') }}</p><h1 style="font-size:21px;margin:0 0 12px">{{ $title }}</h1>
@if($code)<p style="font-size:34px;font-weight:bold;letter-spacing:8px;margin:14px 0">{{ $code }}</p>@endif
@foreach($lines as $l)<p style="margin:0 0 12px">{{ $l }}</p>@endforeach
@if($link)<p style="margin:20px 0 0"><a href="{{ $link }}" style="background:#0b6b45;color:#fff;text-decoration:none;font-weight:bold;padding:13px 22px;border-radius:12px;display:inline-block">{{ $button }}</a></p>@endif
</div></div>
