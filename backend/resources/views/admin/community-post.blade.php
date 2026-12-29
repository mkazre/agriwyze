@extends('layouts.admin')
@section('title', \App\Models\Post::KINDS[$post['kind']] ?? 'Post')
@section('body')
<div class="stack" style="max-width:820px">
@if($post['hidden'])<div class="note warn">This post is hidden from other farmers.</div>@endif
@include('parts.post', ['p' => $post, 'full' => true])
@include('parts.people-actions', ['target' => 'post', 'id' => $post['id'], 'mine' => $post['mine'], 'author' => $post['author_id']])
<div class="card"><h2>Comments</h2><ul class="list">@forelse($comments as $c)<li style="display:block"><strong>{{ $c['author'] }}</strong> <span class="small muted">{{ $c['ago'] }}</span><pre style="overflow-wrap:anywhere">{{ $c['body'] }}</pre>@include('parts.people-actions', ['target' => 'comment', 'id' => $c['id'], 'mine' => $c['mine'], 'author' => $c['author_id']])</li>@empty<li class="muted">No comments yet.</li>@endforelse</ul>
@unless($post['hidden'])<form method="post" action="/admin/community/post/{{ $post['id'] }}/comment" class="stack">@csrf<label>Add a comment<textarea name="body" required maxlength="3000">{{ old('body') }}</textarea></label><button class="btn">Comment</button></form>@endunless</div>
<p class="small muted">Advice here comes from other farmers and is not checked by a vet or agronomist.</p>
</div>
@endsection
