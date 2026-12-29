<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class JournalLine extends Model
{
    protected $guarded = ['id'];

    public $timestamps = false;

    protected $casts = ['debit' => 'float', 'credit' => 'float', 'reconciled_on' => 'date'];

    public function entry()
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    public function account()
    {
        return $this->belongsTo(Account::class);
    }

    public function cycle()
    {
        return $this->belongsTo(Cycle::class);
    }
}
