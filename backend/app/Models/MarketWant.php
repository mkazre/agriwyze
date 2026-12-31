<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** What a buyer is looking for. */
class MarketWant extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['quantity' => 'float', 'price' => 'float', 'by_on' => 'date'];

    public static function open()
    {
        return self::where('status', 'open')->where(fn ($q) => $q->whereNull('by_on')->orWhere('by_on', '>=', today()->toDateString()));
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function answers()
    {
        return $this->belongsToMany(Listing::class, 'market_answers')->withoutGlobalScope('farm')->withPivot('created_at');
    }

    public function def(): array
    {
        return config("market.items.{$this->category}") ?? ['name' => 'Other', 'icon' => 'box'];
    }
}
