<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CircleEntry extends Model
{
    protected $guarded = ['id'];

    /** kind => [name, money in the box, for a member, which groups] */
    public const KINDS = [
        'saving' => ['Saving', 1, true, ['savings', 'coop']], 'loan' => ['Loan given', -1, true, ['savings', 'coop']], 'repay' => ['Loan paid back', 1, true, ['savings', 'coop']], 'fine' => ['Fine', 1, true, ['savings', 'coop']],
        'deliver' => ['Delivery', 0, true, ['coop']], 'payout' => ['Paid to member', -1, true, ['savings', 'coop']], 'income' => ['Other income', 1, false, ['savings', 'coop']], 'sale' => ['Sale', 1, false, ['coop']], 'cost' => ['Cost', -1, false, ['savings', 'coop']],
    ];

    protected $casts = ['amount' => 'float', 'interest' => 'float', 'quantity' => 'float', 'on_day' => 'date', 'due_on' => 'date', 'void_at' => 'datetime'];

    public function person()
    {
        return $this->belongsTo(CirclePerson::class, 'person_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
