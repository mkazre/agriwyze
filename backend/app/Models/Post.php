<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

class Post extends Model
{
    public const KINDS = ['question' => 'Question', 'experience' => 'Experience', 'photo' => 'Photo', 'tip' => 'Tip'];

    protected $guarded = ['id'];

    protected $casts = ['photos' => 'array', 'hidden_at' => 'datetime'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function community()
    {
        return $this->belongsTo(Community::class);
    }

    public function comments()
    {
        return $this->hasMany(Comment::class);
    }

    public function helpful()
    {
        return $this->belongsToMany(User::class, 'post_helpful');
    }

    /** Leaves out hidden posts and people this user has blocked. */
    public function scopeVisibleTo(Builder $q, User $user): void
    {
        $q->whereNull('posts.hidden_at')->whereNotIn('posts.user_id', DB::table('user_blocks')->where('user_id', $user->id)->select('blocked_id'));
    }

    /** Short-lived links, so photos load in the app and browser without being public. */
    public function photoUrls(bool $small = false): array
    {
        return array_map(fn ($n) => URL::temporarySignedRoute('community.photo', now()->addHours(12)->startOfHour(), ['post' => $this->id, 'n' => $n] + ($small ? ['s' => 1] : []), false), array_keys($this->photos ?? []));
    }
}
