<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    public const CATEGORIES = ['feed' => 'Feed', 'medicine' => 'Medicine and vaccines', 'chemical' => 'Crop protection', 'fertiliser' => 'Fertiliser', 'seed' => 'Seed and seedlings', 'equipment' => 'Equipment', 'device' => 'Sensors and devices', 'packaging' => 'Packaging', 'other' => 'Other'];

    protected $guarded = ['id'];

    protected $casts = ['price' => 'float', 'member_price' => 'float', 'tax_rate' => 'float', 'pack_size' => 'float', 'active' => 'boolean', 'white_label' => 'boolean', 'prescription' => 'boolean'];

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function scopeOnSale($q)
    {
        return $q->where('active', true)->where(fn ($w) => $w->whereNull('supplier_id')->orWhereHas('supplier', fn ($s) => $s->where('active', true)));
    }

    /** Packs that can still be ordered. null = the supplier makes or orders it as needed. */
    public function available(): ?int
    {
        $held = (int) OrderLine::where('product_id', $this->id)->whereHas('order', fn ($q) => $q->whereIn('status', ['placed', 'paid', 'packed']))->sum('quantity');
        if ($this->fulfilment === 'supplier') {
            return $this->supplier_stock === null ? null : max(0, $this->supplier_stock - $held);
        }

        return max(0, (int) floor(Item::withoutGlobalScope('farm')->whereKey($this->item_id)->value('on_hand') ?? 0) - $held);
    }

    public function pack(): string
    {
        return $this->pack_size == 1 && $this->pack_unit === 'unit' ? 'Each' : rtrim(rtrim(number_format($this->pack_size, 3), '0'), '.').' '.$this->pack_unit;
    }

    public function icon(): string
    {
        return ['feed' => 'maize', 'medicine' => 'drop', 'chemical' => 'drop', 'fertiliser' => 'leaf', 'seed' => 'sprout', 'equipment' => 'sliders', 'device' => 'bluetooth', 'packaging' => 'box'][$this->category] ?? 'box';
    }
}
