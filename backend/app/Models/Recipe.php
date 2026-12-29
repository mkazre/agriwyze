<?php

namespace App\Models;

class Recipe extends FarmModel
{
    protected $casts = ['yield_quantity' => 'float', 'selling_price' => 'float'];

    public function ingredients()
    {
        return $this->hasMany(RecipeIngredient::class);
    }

    public function outputItem()
    {
        return $this->belongsTo(Item::class, 'output_item_id');
    }

    /** Live cost of one batch at today's average stock cost. */
    public function batchCost(): float
    {
        return round($this->ingredients->sum(fn ($i) => $i->quantity * $i->item->average_cost), 4);
    }
}
