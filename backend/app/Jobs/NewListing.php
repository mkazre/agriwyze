<?php

namespace App\Jobs;

use App\Models\Listing;
use App\Models\MarketWant;
use App\Services\Market;
use App\Services\Notify;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

/** Tells people who look for this that it is now for sale. */
class NewListing implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $listing) {}

    public function handle(Market $market): void
    {
        $l = Listing::open()->find($this->listing);
        if (! $l) {
            return;
        }
        $own = $l->farm->users()->pluck('users.id')->all();
        $to = MarketWant::open()->where('category', $l->category)->pluck('user_id');
        DB::table('market_searches')->orderBy('id')->chunk(500, function ($rows) use ($market, $l, &$to) {
            foreach ($rows as $s) {
                if ($market->browse(['sort' => null] + json_decode($s->filter, true))->whereKey($l->id)->exists()) {
                    $to->push($s->user_id);
                }
            }
        });
        Notify::send($to->unique()->diff($own), 'market', "For sale: {$l->title}", money($l->price)." a {$l->unit}".($l->place ? ", {$l->place}" : ''), $l->path(), null, false, "sale|{$l->id}");
    }
}
