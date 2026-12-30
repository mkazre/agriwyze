<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** Shared by every farm. Only names people choose are shown here, never farm records. */
class Community extends Model
{
    protected $guarded = ['id'];

    public function members()
    {
        return $this->belongsToMany(User::class)->withPivot('moderator', 'banned')->withTimestamps();
    }

    /** The farms this is followed on, and by whom. */
    public function farms()
    {
        return $this->belongsToMany(Farm::class)->withPivot('user_id');
    }

    public function posts()
    {
        return $this->hasMany(Post::class);
    }

    /** One community for each thing people farm. Safe to call on every visit. */
    public static function ensureTopics(): void
    {
        $types = config('enterprises.types');
        $have = self::whereNull('created_by')->pluck('topic')->all();
        foreach (array_diff(array_keys($types), $have) as $key) {
            self::firstOrCreate(['slug' => Str::slug($key)], ['name' => $types[$key]['name'], 'icon' => $types[$key]['icon'], 'topic' => $key, 'about' => 'Questions, photos and experience from people who farm '.lcfirst($types[$key]['name']).'.']);
        }
    }

    public function membership(User $user): ?object
    {
        return $this->members()->whereKey($user->id)->first()?->pivot;
    }

    public function moderatedBy(User $user): bool
    {
        return $user->is_staff || (bool) $this->membership($user)?->moderator;
    }
}
