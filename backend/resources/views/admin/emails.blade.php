@extends('layouts.admin')
@section('title', 'Emails')
@section('body')
<div class="cols"><div class="card"><h2>Your emails from {{ $farm->name }}</h2><p class="muted">They guide you through the day. Only you see these choices, and each of your farms has its own.</p>
@if(! $on)<div class="note warn">Emails are not switched on yet. Your choices are saved for when they are.</div>@endif
@if($kinds->isEmpty())<p>Your package has no farm emails. Your list on the Today page has the same jobs.</p>@else
<form method="post" class="stack">@csrf
@foreach($kinds as $k => [$name, $about])<label class="pick"><input type="checkbox" name="mail_{{ $k }}" value="1" @checked(old('mail_at') ? old("mail_$k") : $my->{"mail_$k"})>{{ $name }}<span>{{ $about }}</span></label>@endforeach
<div class="fields"><label>Send my morning plan at<input type="time" name="mail_at" required value="{{ old('mail_at', $my->mail_at) }}"></label>
@if($owner)<label>Time zone of the farm<select name="timezone">@foreach(collect(timezone_identifiers_list())->sortBy(fn ($z) => str_starts_with($z, 'Africa/') ? "0$z" : "1$z") as $z)<option value="{{ $z }}" @selected(old('timezone', $farm->timezone) === $z)>{{ str_replace(['/', '_'], [', ', ' '], $z) }}</option>@endforeach</select></label>@endif</div>
<p class="small muted">It is now {{ now($farm->timezone)->format('H:i') }} on your farm. The weekly report comes on Mondays, an hour after your morning plan.</p>
<button class="btn">Save</button></form>@endif</div>
@if($kinds->isNotEmpty())<div class="card"><h2>See one now</h2><p>We send it to {{ auth()->user()->email }} with today's real information.</p><div class="row">@foreach(['daily' => 'Send my morning plan', 'weekly' => 'Send my weekly report'] as $k => $t)@if(isset($kinds[$k]))<form method="post" action="/admin/emails/sample">@csrf<input type="hidden" name="kind" value="{{ $k }}"><button class="btn alt">{{ $t }}</button></form>@endif @endforeach</div>
<p class="small muted">The phone app also rings at the time of each reminder, with or without a signal.</p></div>@endif</div>
@endsection
