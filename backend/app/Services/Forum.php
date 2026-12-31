<?php

namespace App\Services;

use App\Models\Comment;
use App\Models\Community;
use App\Models\Post;
use App\Models\User;
use App\Support\CurrentFarm;
use App\Support\Shelf;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Community rules shared by the website and the phone app. */
class Forum
{
    /** Different people who must report something before it is hidden for a moderator to check. */
    private const REPORTS_TO_HIDE = 3;

    public const REASONS = ['Dangerous advice', 'Scam or selling fakes', 'Abuse or hate', 'Private information', 'Spam', 'Something else'];

    public static function postRules(): array
    {
        return ['kind' => 'required|in:'.implode(',', array_keys(Post::KINDS)), 'body' => 'required|string|max:5000', 'photos' => 'nullable|array|max:4', 'photos.*' => Shelf::RULE];
    }

    public function join(Community $c, User $u): void
    {
        $c->members()->syncWithoutDetaching([$u->id]);
        // Followed on this farm only. The name and any ban go with the person.
        if ($farm = app(CurrentFarm::class)->id()) {
            DB::table('community_farm')->insertOrIgnore(['community_id' => $c->id, 'farm_id' => $farm, 'user_id' => $u->id]);
        }
    }

    public function leave(Community $c, User $u): void
    {
        DB::table('community_farm')->where(['community_id' => $c->id, 'farm_id' => app(CurrentFarm::class)->id(), 'user_id' => $u->id])->delete();
        if (DB::table('community_farm')->where(['community_id' => $c->id, 'user_id' => $u->id])->exists()) {
            return; // still followed on another farm
        }
        // Keep the row of a banned member, or leaving and joining again would lift the ban.
        DB::table('community_user')->where(['community_id' => $c->id, 'user_id' => $u->id, 'banned' => false])->delete();
    }

    public function create(User $u, array $d): Community
    {
        $slug = Str::slug($d['name']);
        if ($slug === '' || Community::where('slug', $slug)->exists()) {
            throw ValidationException::withMessages(['name' => $slug === '' ? 'Use letters in the name.' : 'A community with that name already exists.']);
        }

        return DB::transaction(function () use ($u, $d, $slug) {
            $c = Community::create($d + ['slug' => $slug, 'created_by' => $u->id, 'icon' => config('enterprises.types.'.($d['topic'] ?? '').'.icon', 'sprout')]);
            $c->members()->attach($u->id, ['moderator' => true]);
            $this->join($c, $u);

            return $c;
        });
    }

    private function mustTakePart(Community $c, User $u): void
    {
        if ($c->membership($u)?->banned) {
            throw ValidationException::withMessages(['body' => 'A moderator has stopped you from posting in this community.']);
        }
        $this->join($c, $u);
    }

    /** @param UploadedFile[] $photos */
    public function post(Community $c, User $u, string $kind, string $body, array $photos = [], ?string $uuid = null): Post
    {
        $this->mustTakePart($c, $u);
        if ($uuid && $old = Post::where(['user_id' => $u->id, 'client_uuid' => $uuid])->first()) {
            return $old;
        }

        $access = app(\App\Support\Access::class);
        if (app(\App\Support\CurrentFarm::class)->id()) {
            $access->need('posts');
            $access->need('storage_mb', count($photos) * 0.2);
        }

        $post = Post::create(['community_id' => $c->id, 'user_id' => $u->id, 'client_uuid' => $uuid, 'kind' => $kind, 'body' => $body, 'photos' => array_map(self::storePhoto(...), array_values($photos))]);
        Notify::send($c->members()->wherePivot('banned', false)->pluck('users.id')->reject(fn ($id) => $id === $u->id), 'posts', "{$u->shownName()} posted in {$c->name}", $body, "/admin/community/post/{$post->id}", null, false, "post|{$post->id}");

        return $post;
    }

    public static function storePhoto(UploadedFile $file): string
    {
        return Shelf::photo($file, 'community');
    }

    public function comment(Post $p, User $u, string $body): Comment
    {
        $this->mustTakePart($p->community, $u);

        $c = $p->comments()->create(['user_id' => $u->id, 'body' => $body]);
        // The writer, and everyone who joined in. Not people who have blocked this person.
        $to = $p->comments()->distinct()->pluck('user_id')->push($p->user_id)->unique()->diff([$u->id])->diff(DB::table('user_blocks')->where('blocked_id', $u->id)->pluck('user_id'));
        Notify::send($to, 'community', "{$u->shownName()} answered in {$p->community->name}", $body, "/admin/community/post/{$p->id}", null, false, "comment|{$c->id}");

        return $c;
    }

    public function report(string $target, int $id, User $u, string $reason): void
    {
        $item = $target === 'post' ? Post::findOrFail($id) : Comment::findOrFail($id);
        DB::table('reports')->insertOrIgnore(['target' => $target, 'target_id' => $id, 'user_id' => $u->id, 'reason' => $reason, 'created_at' => now(), 'updated_at' => now()]);
        if (! $item->hidden_at && DB::table('reports')->where(['target' => $target, 'target_id' => $id])->whereNull('resolved_at')->count() >= self::REPORTS_TO_HIDE) {
            $item->update(['hidden_at' => now()]);
        }
    }

    public function block(User $u, int $other): void
    {
        if ($u->id !== $other && User::whereKey($other)->exists()) {
            DB::table('user_blocks')->insertOrIgnore(['user_id' => $u->id, 'blocked_id' => $other]);
        }
    }

    /** A moderator hides, restores or bans. The author can delete their own words. */
    public function moderate(Post|Comment $item, User $u, string $action): void
    {
        $community = $item instanceof Post ? $item->community : $item->post->community;
        $target = $item instanceof Post ? 'post' : 'comment';
        if ($action === 'delete') {
            abort_unless($item->user_id === $u->id, 403);
            $photos = $item instanceof Post ? ($item->photos ?? []) : [];
            $item->delete();
            Shelf::delete($photos);

            return;
        }
        abort_unless($community->moderatedBy($u), 403, 'Only a moderator can do this.');
        if ($action === 'ban') {
            abort_if($item->user_id === $u->id, 422, 'You cannot ban yourself.');
            $community->members()->syncWithoutDetaching([$item->user_id => ['banned' => true, 'moderator' => false]]);
        }
        $item->update(['hidden_at' => $action === 'restore' ? null : now()]);
        DB::table('reports')->where(['target' => $target, 'target_id' => $item->id])->update(['resolved_at' => now()]);
    }
}
