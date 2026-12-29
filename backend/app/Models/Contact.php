<?php

namespace App\Models;

class Contact extends FarmModel
{
    public function invoices()
    {
        return $this->hasMany(Invoice::class);
    }
}
