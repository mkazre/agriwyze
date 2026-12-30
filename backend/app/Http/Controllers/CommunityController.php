<?php

namespace App\Http\Controllers;

use App\Models\Comment;
use App\Models\Community;
use App\Models\Post;
use App\Models\User;
use App\Services\Forum;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** Farmer communities. The same actions answer the website with pages and the phone with JSON. */
class CommunityController extends Controller
{
    public function __construct(private Forum $forum) {}

    private function api(): bool
    {
        return request()->is('api/*');
    }

    private function done(string $message)
    {
        return $this->api() ? response()->json(['ok' => true]) : back()->with('ok', $message);
    }

    private function find(string $slug): Community
    {
        return Community::where('slug', $slug)->firstOrFail();
    }

    private function row(Community $c, User $u): array
    {
        return $c->only('slug', 'name', 'icon', 'about', 'topic') + ['members' => $c->members_count, 'posts' => $c->posts_count, 'joined' => (bool) $c->joined];
    }

    public static function postData(Post $p, User $u): array
    {
        return $p->only('id', 'kind', 'body') + [
            'author' => $p->user->shownName(), 'author_id' => $p->user_id, 'mine' => $p->user_id === $u->id, 'community' => $p->community->only('slug', 'name', 'icon'),
            'photos' => $p->photoUrls(), 'comments' => $p->comments_count, 'helpful' => $p->helpful_count, 'marked' => (bool) $p->marked, 'hidden' => (bool) $p->hidden_at, 'at' => $p->created_at->toIso8601String(), 'ago' => $p->created_at->diffForHumans(),
        ];
    }

    private function posts(User $u)
    {
        return Post::with(['user', 'community'])->withCount(['helpful', 'comments' => fn ($q) => $q->visibleTo($u)])->withExists(['helpful as marked' => fn ($q) => $q->whereKey($u->id)]);
    }

    public function index(Request $request)
    {
        Community::ensureTopics();
        $u = $request->user();
        $all = Community::withCount(['members', 'posts' => fn ($q) => $q->visibleTo($u)])->withExists(['farms as joined' => fn ($q) => $q->where('farms.id', app(\App\Support\CurrentFarm::class)->id())->where('community_farm.user_id', $u->id)])->orderBy('name')->get();
        $mine = $all->where('joined', true);
        $feed = $this->posts($u)->visibleTo($u)->when($mine->isNotEmpty(), fn ($q) => $q->whereIn('community_id', $mine->pluck('id')))->latest('id')->take(20)->get()->map(fn ($p) => self::postData($p, $u));
        $data = ['communities' => $all->map(fn ($c) => $this->row($c, $u))->values(), 'feed' => $feed, 'name' => $u->shownName()];

        return $this->api() ? $data : view('admin.community', $data);
    }

    public function show(Request $request, string $slug)
    {
        Community::ensureTopics();
        $u = $request->user();
        $c = Community::withCount(['members', 'posts' => fn ($q) => $q->visibleTo($u)])->withExists(['farms as joined' => fn ($q) => $q->where('farms.id', app(\App\Support\CurrentFarm::class)->id())->where('community_farm.user_id', $u->id)])->where('slug', $slug)->firstOrFail();
        $moderator = $c->moderatedBy($u);
        $term = $request->string('q')->trim()->limit(80, '')->value();
        $kind = $request->input('kind');
        $page = $this->posts($u)->where('community_id', $c->id)->visibleTo($u)->when($term, fn ($q) => $q->where('body', 'like', '%'.addcslashes($term, '%_\\').'%'))->when(is_string($kind) && isset(Post::KINDS[$kind]), fn ($q) => $q->where('kind', $kind))->latest('id')->simplePaginate(20)->withQueryString();
        $data = ['community' => $this->row($c, $u), 'posts' => collect($page->items())->map(fn ($p) => self::postData($p, $u)), 'more' => $page->hasMorePages()];
        if ($this->api()) {
            return $data;
        }
        $waiting = $moderator ? $this->posts($u)->where('community_id', $c->id)->where(fn ($q) => $q->whereNotNull('hidden_at')->orWhereIn('id', DB::table('reports')->where('target', 'post')->whereNull('resolved_at')->select('target_id')))->latest('id')->take(30)->get()->map(fn ($p) => self::postData($p, $u)) : collect();
        $comments = $moderator ? Comment::with(['user', 'post'])->whereHas('post', fn ($q) => $q->where('community_id', $c->id))->where(fn ($q) => $q->whereNotNull('hidden_at')->orWhereIn('id', DB::table('reports')->where('target', 'comment')->whereNull('resolved_at')->select('target_id')))->latest('id')->take(30)->get() : collect();

        return view('admin.community-show', $data + ['page' => $page, 'waiting' => $waiting, 'waitingComments' => $comments]);
    }

    public function read(Request $request, int $id)
    {
        $u = $request->user();
        $post = $this->posts($u)->findOrFail($id);
        $moderator = $post->community->moderatedBy($u);
        abort_if($post->hidden_at && ! $moderator && $post->user_id !== $u->id, 404);
        $comments = $post->comments()->with('user')->visibleTo($u)->oldest('id')->take(300)->get()->map(fn ($c) => $c->only('id', 'body') + ['author' => $c->user->shownName(), 'author_id' => $c->user_id, 'mine' => $c->user_id === $u->id, 'ago' => $c->created_at->diffForHumans()]);
        $data = ['post' => self::postData($post, $u), 'comments' => $comments];

        return $this->api() ? $data : view('admin.community-post', $data + ['moderator' => $moderator]);
    }

    public function create(Request $request)
    {
        $data = $request->validate(['name' => 'required|string|min:3|max:60', 'about' => 'nullable|string|max:500', 'topic' => ['nullable', Rule::in(array_keys(config('enterprises.types')))]]);

        return redirect('/admin/community/c/'.$this->forum->create($request->user(), $data)->slug)->with('ok', 'Your community is open. You are its moderator.');
    }

    public function name(Request $request)
    {
        $request->user()->forceFill($request->validate(['community_name' => 'required|string|min:2|max:40']))->save();

        return $this->done('This is the name other farmers will see.');
    }

    public function join(Request $request, string $slug)
    {
        $c = $this->find($slug);
        $request->boolean('leave') ? $this->forum->leave($c, $request->user()) : $this->forum->join($c, $request->user());

        return $this->done($request->boolean('leave') ? 'You left this community.' : 'Welcome. New posts will show on your community page.');
    }

    public function post(Request $request, string $slug)
    {
        $d = $request->validate(Forum::postRules() + ['uuid' => 'nullable|uuid']);
        $post = $this->forum->post($this->find($slug), $request->user(), $d['kind'], $d['body'], $request->file('photos', []), $d['uuid'] ?? null);

        return $this->api() ? response()->json(['id' => $post->id], 201) : redirect("/admin/community/post/{$post->id}")->with('ok', 'Posted.');
    }

    private function visible(Request $request, int $id): Post
    {
        return Post::visibleTo($request->user())->findOrFail($id);
    }

    public function comment(Request $request, int $id)
    {
        $this->forum->comment($this->visible($request, $id), $request->user(), $request->validate(['body' => 'required|string|max:3000'])['body']);

        return $this->done('Comment added.');
    }

    public function helpful(Request $request, int $id)
    {
        $this->visible($request, $id)->helpful()->toggle([$request->user()->id]);

        return $this->api() ? response()->json(['ok' => true]) : back();
    }

    public function report(Request $request, string $target, int $id)
    {
        $this->forum->report($target, $id, $request->user(), $request->validate(['reason' => ['required', Rule::in(Forum::REASONS)]])['reason']);

        return $this->done('Thank you. A moderator will check it.');
    }

    public function block(Request $request, int $id)
    {
        $this->forum->block($request->user(), $id);

        return $this->api() ? response()->json(['ok' => true]) : redirect('/admin/community')->with('ok', 'You will no longer see posts or comments from this person.');
    }

    public function moderate(Request $request, string $target, int $id, string $action)
    {
        $item = $target === 'post' ? Post::findOrFail($id) : Comment::findOrFail($id);
        $community = $target === 'post' ? $item->community : $item->post->community;
        $this->forum->moderate($item, $request->user(), $action);

        return $this->api() ? response()->json(['ok' => true]) : redirect('/admin/community/c/'.$community->slug)->with('ok', 'Done.');
    }

    /** Reached only through a signed, expiring link. */
    public function photo(int $post, int $n)
    {
        $path = Post::findOrFail($post)->photos[$n] ?? abort(404);

        return Storage::response($path, null, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, max-age=43200', 'X-Content-Type-Options' => 'nosniff']);
    }
}
