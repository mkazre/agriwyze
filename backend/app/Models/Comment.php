<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Comment extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['hidden_at' => 'datetime'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function post()
    {
        return $this->belongsTo(Post::class);
    }

    public function scopeVisibleTo(Builder $q, User $user): void
    {
        $q->whereNull('comments.hidden_at')->whereNotIn('comments.user_id', DB::table('user_blocks')->where('user_id', $user->id)->select('blocked_id'));
    }
}
