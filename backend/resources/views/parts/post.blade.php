<article class="card">
<div class="row" style="justify-content:space-between"><div><strong>{{ $p['author'] }}</strong> <span class="small muted">in <a href="/admin/community/c/{{ $p['community']['slug'] }}">{{ $p['community']['icon'] }} {{ $p['community']['name'] }}</a>, {{ $p['ago'] }}</span></div><span class="tag">{{ \App\Models\Post::KINDS[$p['kind']] ?? '' }}</span></div>
<pre style="margin:10px 0;overflow-wrap:anywhere">{{ empty($full) ? \Illuminate\Support\Str::limit($p['body'], 600) : $p['body'] }}</pre>
@if($p['photos'])<div class="photos">@foreach($p['photos'] as $i => $src)<a href="{{ $src }}"><img src="{{ $src }}" loading="lazy" alt="Photo {{ $i + 1 }} from {{ $p['author'] }}"></a>@endforeach</div>@endif
<div class="row" style="margin-top:10px"><form method="post" action="/admin/community/post/{{ $p['id'] }}/helpful">@csrf<button class="btn sm {{ $p['marked'] ? '' : 'alt' }}" aria-pressed="{{ $p['marked'] ? 'true' : 'false' }}">Helpful{{ $p['helpful'] ? ' ('.$p['helpful'].')' : '' }}</button></form>
@if(empty($full))<a href="/admin/community/post/{{ $p['id'] }}">{{ $p['comments'] ? $p['comments'].' '.\Illuminate\Support\Str::plural('comment', $p['comments']) : 'Comment' }}</a>@endif</div>
</article>
