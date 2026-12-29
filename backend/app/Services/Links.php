<?php

namespace App\Services;

use App\Models\Alert;
use App\Models\Animal;
use App\Models\Cycle;
use App\Models\DailyRecord;
use App\Models\Harvest;
use App\Models\Item;
use App\Models\Treatment;
use App\Support\Access;
use Illuminate\Validation\ValidationException;

/** Where one module feeds another: feed given, medicine used, produce picked, animals lost. */
class Links
{
    public function __construct(private Stock $stock) {}

    /**
     * Feed in a daily record leaves the store room and is charged to the batch. Saving the
     * day again moves only the difference. A shortage never blocks the record.
     */
    public function feed(DailyRecord $r): void
    {
        $cycle = $r->cycle ?? Cycle::find($r->cycle_id);
        if (! $cycle?->feed_item_id || $r->feed_kg === null) {
            return;
        }
        $item = Item::find($cycle->feed_item_id);
        $more = round((float) $r->feed_kg - (float) $r->feed_issued_kg, 3);
        if (! $item || $more == 0.0) {
            return;
        }
        $move = $more > 0 ? min($more, $item->on_hand) : $more;
        if ($move != 0.0) {
            app(Access::class)->without(fn () => $this->stock->move($item, 'use', -$move, $r->date, null, $cycle->id, "Daily record, {$cycle->name}"));
            $r->forceFill(['feed_issued_kg' => round($r->feed_issued_kg + $move, 3)])->save();
        }
        if ($more > $move && ! Alert::whereNull('resolved_at')->where('title', "Check stock of {$item->name}")->exists()) {
            Alert::create(['cycle_id' => $cycle->id, 'level' => 'warning', 'title' => "Check stock of {$item->name}", 'body' => 'You recorded more feed than the store room shows. Count the bags, or enter the purchase that is missing.']);
        }
    }

    /** Medicine from stock: takes it out, and never lets the waiting time be shorter than the product's own. */
    public function treating(array $d): array
    {
        if (! empty($d['item_id'])) {
            $item = Item::findOrFail($d['item_id']);
            $d['withdrawal_days'] = max((int) $d['withdrawal_days'], $item->withdrawal_days);
            $d['milk_egg_withdrawal_days'] = max((int) $d['milk_egg_withdrawal_days'], $item->milk_egg_withdrawal_days);
            $d['active_ingredient'] = ($d['active_ingredient'] ?? null) ?: $item->active_ingredient;
            if (! empty($d['item_quantity']) && $d['item_quantity'] > $item->on_hand) {
                throw ValidationException::withMessages(['item_quantity' => "Only {$item->on_hand} {$item->unit} of {$item->name} is in stock."]);
            }
        }

        return $d;
    }

    public function treated(Treatment $t): void
    {
        if ($t->wasRecentlyCreated && $t->item_id && $t->item_quantity > 0) {
            $this->stock->move(Item::findOrFail($t->item_id), 'use', -$t->item_quantity, $t->date, null, $t->cycle_id ?? $t->animal?->cycle_id, "Treatment: {$t->product}");
        }
    }

    /** Produce goes into stock at no cost: growing it is already charged to the batch. */
    public function harvested(Harvest $h): void
    {
        if ($h->wasRecentlyCreated && $h->item_id && $h->quantity_kg > 0) {
            $this->stock->move(Item::findOrFail($h->item_id), 'harvest', (float) $h->quantity_kg, $h->date, 0.0, $h->cycle_id, "Harvest, {$h->cycle?->name}");
        }
    }

    /** A death or sale in the register also counts in the herd's daily record. */
    public function left(Animal $a, string $type, string $date): void
    {
        if (! $a->cycle_id) {
            return;
        }
        $r = DailyRecord::where('cycle_id', $a->cycle_id)->whereDate('date', $date)->first() ?? app(Access::class)->without(fn () => DailyRecord::create(['cycle_id' => $a->cycle_id, 'date' => $date]));
        $field = $type === 'death' ? 'deaths' : 'culls';
        $r->update([$field => (int) $r->$field + 1]);
    }
}
