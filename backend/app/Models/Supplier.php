<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Supplier extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['partner_until' => 'date', 'active' => 'boolean', 'commission_percent' => 'float', 'member_discount' => 'float', 'partner_fee' => 'float'];

    public function products()
    {
        return $this->hasMany(Product::class);
    }

    public function payouts()
    {
        return $this->hasMany(SupplierPayout::class);
    }

    public function isPartner(): bool
    {
        return $this->active && $this->partner_until?->gte(today());
    }

    /** What we have collected for this supplier and not yet paid over. */
    public function owed(): float
    {
        $lines = OrderLine::where('supplier_id', $this->id)->where('fulfilment', 'supplier')->whereHas('order', fn ($q) => $q->whereIn('status', ['shipped', 'delivered']))->get();

        return round($lines->sum(fn ($l) => $l->net + $l->tax - $l->commission) - $this->payouts()->sum('amount'), 2);
    }
}
