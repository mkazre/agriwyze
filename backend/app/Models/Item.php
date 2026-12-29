<?php

namespace App\Models;

class Item extends FarmModel
{
    protected $casts = ['on_hand' => 'float', 'average_cost' => 'float', 'reorder_level' => 'float', 'expires_on' => 'date'];

    public function movements()
    {
        return $this->hasMany(StockMovement::class);
    }

    public function expenseAccount()
    {
        return $this->belongsTo(Account::class, 'expense_account_id');
    }
}
