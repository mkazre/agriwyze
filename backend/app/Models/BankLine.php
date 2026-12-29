<?php

namespace App\Models;

class BankLine extends FarmModel
{
    protected $casts = ['date' => 'date', 'amount' => 'float', 'ignored' => 'boolean'];

    public function match()
    {
        return $this->belongsTo(JournalLine::class, 'journal_line_id');
    }

    public function account()
    {
        return $this->belongsTo(Account::class);
    }
}
