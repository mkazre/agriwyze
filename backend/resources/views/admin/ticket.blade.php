@extends('layouts.admin')
@section('title', "Ticket #{$t->id}")
@section('actions')<a class="btn alt" href="/admin/support">All tickets</a>@endsection
@section('body')
<div class="stack"><h2>{{ $t->subject }}</h2><p><span class="tag">{{ \App\Models\Ticket::STATUS[$t->status] }}</span></p>@if($t->context)<details><summary>What we were told with it</summary><pre class="small">{{ $t->context }}</pre></details>@endif
@include('parts.ticket-messages', ['base' => '/admin/support'])
<div class="card"><form method="post" enctype="multipart/form-data" class="fields">@csrf<label class="wide">{{ $t->status === 'closed' ? 'Write again to open it' : 'Reply' }}<textarea name="body" required maxlength="5000"></textarea></label><label>Photo<input type="file" name="photo" accept="image/jpeg,image/png,image/webp"></label><button class="btn">Send</button></form>@if($t->status !== 'closed')<form method="post">@csrf<input type="hidden" name="close" value="1"><button class="link">It is solved, close it</button></form>@endif</div></div>
@endsection
