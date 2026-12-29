<?php

namespace App\Services;

use App\Models\Item;
use App\Models\Recipe;
use App\Models\StockMovement;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Weighted-average inventory. Every movement that changes value also posts to the ledger. */
class Stock
{
    public function __construct(private Ledger $ledger) {}

    public function move(Item $item, string $kind, float $quantity, string|CarbonInterface $date, ?float $unitCost = null, ?int $cycleId = null, ?string $note = null): StockMovement
    {
        return DB::transaction(function () use ($item, $kind, $quantity, $date, $unitCost, $cycleId, $note) {
            $item = Item::lockForUpdate()->findOrFail($item->id);
            $after = round($item->on_hand + $quantity, 3);
            if ($after < 0) {
                throw ValidationException::withMessages(['quantity' => "Only {$item->on_hand} {$item->unit} of {$item->name} is in stock."]);
            }
            $cost = $quantity > 0 ? ($unitCost ?? $item->average_cost) : $item->average_cost;
            if ($quantity > 0 && $after > 0) {
                $item->average_cost = ($item->on_hand * $item->average_cost + $quantity * $cost) / $after;
            }
            $item->on_hand = $after;
            $item->save();
            $movement = StockMovement::create(['item_id' => $item->id, 'cycle_id' => $cycleId, 'date' => $date, 'kind' => $kind, 'quantity' => $quantity, 'unit_cost' => $cost, 'note' => $note]);

            $value = round(abs($quantity) * $cost, 2);
            $expense = $item->expense_account_id ?? config("farm.item_expense.{$item->category}", '6020');
            $other = match ($kind) {
                'use' => $expense,
                'sale' => '5200',
                'adjustment' => '5300',
                'opening' => '3000',
                default => null, // purchase posts with its invoice; recipes move value within inventory
            };
            if ($other !== null && $value > 0) {
                [$debit, $credit] = $quantity > 0 ? ['1200', $other] : [$other, '1200'];
                $this->ledger->post($date, ucfirst($kind).": {$item->name}", [
                    ['account' => $debit, 'debit' => $value, 'cycle_id' => $debit === '1200' ? null : $cycleId],
                    ['account' => $credit, 'credit' => $value, 'cycle_id' => $credit === '1200' ? null : $cycleId],
                ], $movement);
            }

            return $movement;
        });
    }

    /** Reverses the movements made by a voided invoice. */
    public function undo(string $note): void
    {
        foreach (StockMovement::with('item')->where('note', $note)->get() as $m) {
            $item = Item::lockForUpdate()->findOrFail($m->item_id);
            $after = round($item->on_hand - $m->quantity, 3);
            if ($after < 0) {
                throw ValidationException::withMessages(['quantity' => "{$item->name} from this purchase has already been used, so it cannot be voided."]);
            }
            $value = $item->on_hand * $item->average_cost - $m->quantity * $m->unit_cost;
            $item->update(['on_hand' => $after, 'average_cost' => $after > 0 ? max(0, $value / $after) : 0]);
            StockMovement::create(['item_id' => $item->id, 'cycle_id' => $m->cycle_id, 'date' => now(), 'kind' => 'void', 'quantity' => -$m->quantity, 'unit_cost' => $m->unit_cost, 'note' => "Void of {$note}"]);
            if ($m->kind === 'sale' && ($cost = round(abs($m->quantity) * $m->unit_cost, 2)) > 0) {
                $this->ledger->post(now(), "Void of {$note}", [
                    ['account' => '1200', 'debit' => $cost], ['account' => '5200', 'credit' => $cost, 'cycle_id' => $m->cycle_id],
                ]);
            }
        }
    }

    /** Mixes $batches of a recipe: takes ingredients out and puts the product in at true cost. */
    public function produce(Recipe $recipe, float $batches, string $date): StockMovement
    {
        if (! $recipe->outputItem) {
            throw ValidationException::withMessages(['recipe' => 'Choose the stock item this recipe makes first.']);
        }

        return DB::transaction(function () use ($recipe, $batches, $date) {
            $cost = 0;
            foreach ($recipe->ingredients()->with('item')->get() as $ingredient) {
                $used = $this->move($ingredient->item, 'consume', -$ingredient->quantity * $batches, $date, note: "For {$recipe->name}");
                $cost += abs($used->quantity) * $used->unit_cost;
            }
            $made = $recipe->yield_quantity * $batches;

            return $this->move($recipe->outputItem, 'produce', $made, $date, $cost / $made, note: "Made from {$recipe->name}");
        });
    }
}
