<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CirclePerson extends Model
{
    protected $guarded = ['id'];

    public const ROLES = ['chair' => 'Chairperson', 'treasurer' => 'Treasurer', 'secretary' => 'Secretary', 'member' => 'Member'];

    protected $table = 'circle_people';

    public function officer(): bool
    {
        return $this->state === 'in' && $this->role !== 'member';
    }

    public function circle()
    {
        return $this->belongsTo(Circle::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
