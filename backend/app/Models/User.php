<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = ['name', 'email', 'password'];

    protected $hidden = ['password', 'remember_token'];

    /** The name other farmers see. Falls back to the first name, never the full name or email. */
    public function shownName(): string
    {
        return $this->community_name ?: strtok(trim($this->name), ' ') ?: 'Farmer';
    }

    protected function casts(): array
    {
        return ['email_verified_at' => 'datetime', 'password' => 'hashed', 'is_staff' => 'boolean', 'is_super' => 'boolean', 'journey' => 'array'];
    }

    public function farms()
    {
        return $this->belongsToMany(Farm::class)->withPivot('role')->withTimestamps();
    }
}
