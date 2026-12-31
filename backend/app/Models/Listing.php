<?php

namespace App\Models;

use App\Support\Shelf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/** Something a farm offers in the market. Farms see their own; buyers use open(). */
class Listing extends FarmModel
{
    public const STATUS = ['draft' => 'Not shown yet', 'live' => 'For sale', 'paused' => 'Paused', 'sold' => 'Sold out', 'ended' => 'Ended', 'hidden' => 'Taken down'];

    protected $casts = ['photos' => 'array', 'animals' => 'array', 'price' => 'float', 'quantity' => 'float', 'minimum' => 'float', 'delivery_fee' => 'float', 'latitude' => 'float', 'longitude' => 'float', 'offers' => 'boolean', 'pickup' => 'boolean', 'delivery' => 'boolean', 'proof' => 'boolean', 'ready_on' => 'date', 'ends_on' => 'date', 'live_at' => 'datetime'];

    protected static function booted(): void
    {
        static::deleting(fn (self $l) => Shelf::delete($l->photos));
    }

    /** What anyone may see, of every farm in good standing. */
    public static function open(): Builder
    {
        return self::withoutGlobalScope('farm')->where('listings.status', 'live')->where('listings.quantity', '>', 0)
            ->where(fn ($q) => $q->whereNull('listings.ends_on')->orWhere('listings.ends_on', '>=', today()->toDateString()))
            ->whereHas('farm', fn ($f) => $f->where('kind', 'farm')->whereHas('subscription', fn ($s) => $s->whereNull('suspended_at')));
    }

    public function def(): array
    {
        return config("market.items.{$this->category}") ?? ['name' => 'Other', 'group' => 'crops', 'icon' => 'box', 'units' => ['kg'], 'wait' => null, 'from' => [], 'books' => '4000'];
    }

    public function path(): string
    {
        return "/market/{$this->id}-".(Str::slug($this->title) ?: 'for-sale');
    }

    /** People order now and get it later. */
    public function ahead(): bool
    {
        return $this->ready_on && $this->ready_on->isAfter(today());
    }

    public function cycle()
    {
        return $this->belongsTo(Cycle::class)->withoutGlobalScope('farm');
    }

    public function item()
    {
        return $this->belongsTo(Item::class)->withoutGlobalScope('farm');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function orders()
    {
        return $this->hasMany(MarketOrder::class)->withoutGlobalScope('farm');
    }
}
