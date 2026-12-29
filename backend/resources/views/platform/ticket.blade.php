@extends('layouts.admin')
@section('title', "Ticket #{$t->id}")
@section('actions')<a class="btn alt" href="/platform/tickets">All tickets</a>@endsection
@section('body')
<div class="cols"><div class="stack"><h2>{{ $t->subject }}</h2>@if($t->context)<details open class="card fold"><summary>Where it came from</summary><pre class="small">{{ $t->context }}</pre></details>@endif @include('parts.ticket-messages', ['base' => '/platform/tickets', 'staff' => true])
<div class="card"><form method="post" enctype="multipart/form-data" class="fields">@csrf<label class="wide">Your answer<textarea name="body" required maxlength="5000" style="min-height:150px"></textarea></label><label>Photo<input type="file" name="photo" accept="image/jpeg,image/png,image/webp"></label><button class="btn">Send answer</button></form></div></div>
<div class="card"><h2>{{ $t->user->name }}</h2><p>{{ $t->user->email }}</p><p><a href="/platform/customers/{{ $t->farm_id }}">{{ $t->farm->name }}</a>, {{ $t->farm->region }}<br>{{ $t->farm->subscription?->package->name }}</p><p class="small muted">{{ config('farm.purposes.'.$t->farm->purpose) }}. {{ config('farm.experience.'.$t->farm->experience) }}.</p>@if($t->status !== 'closed')<form method="post">@csrf<input type="hidden" name="close" value="1"><button class="btn alt">Close without answering</button></form>@endif</div></div>
@endsection
