<?php

namespace App\Services;

use App\Models\Account;
use App\Models\FixedAsset;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Payment;
use App\Models\Treatment;
use App\Models\Valuation;
use App\Models\WorkLog;
use App\Support\CurrentFarm;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The only class that writes to the general ledger. Entries always balance, are
 * never edited (only reversed), and respect the period lock.
 */
class Ledger
{
    public function __construct(private CurrentFarm $current) {}

    public function account(string $code): Account
    {
        return Account::where('code', $code)->firstOrFail();
    }

    /** @param array<int, array{account: string|int, debit?: float, credit?: float, cycle_id?: ?int, memo?: ?string}> $lines */
    public function post(string|CarbonInterface $date, string $memo, array $lines, ?Model $source = null, ?int $reverses = null, ?string $kind = null): JournalEntry
    {
        $date = Carbon::parse($date)->startOfDay();

        return DB::transaction(function () use ($date, $memo, $lines, $source, $reverses, $kind) {
            // Locking the farm row serialises numbering and the period check.
            $farm = $this->current->farm->newQuery()->lockForUpdate()->findOrFail($this->current->id());
            if ($farm->books_locked_until && $date->lte($farm->books_locked_until)) {
                $this->fail('date', 'The books are locked up to '.$farm->books_locked_until->format('j M Y').'.');
            }

            $rows = [];
            $balance = 0;
            foreach ($lines as $line) {
                $debit = (int) round(($line['debit'] ?? 0) * 100);
                $credit = (int) round(($line['credit'] ?? 0) * 100);
                if ($debit < 0 || $credit < 0 || ($debit && $credit)) {
                    $this->fail('lines', 'Each line needs either a debit or a credit, and neither can be negative.');
                }
                if (! $debit && ! $credit) {
                    continue;
                }
                $balance += $debit - $credit;
                // Integer keys are ids, strings are account codes.
                $account = is_int($line['account']) ? Account::findOrFail($line['account']) : $this->account($line['account']);
                $rows[] = [
                    'account_id' => $account->id,
                    'cycle_id' => $line['cycle_id'] ?? null,
                    'debit' => $debit / 100,
                    'credit' => $credit / 100,
                    'memo' => $line['memo'] ?? null,
                ];
            }
            if ($balance !== 0) {
                $this->fail('lines', 'Debits and credits differ by '.number_format(abs($balance) / 100, 2).'.');
            }
            if (count($rows) < 2) {
                $this->fail('lines', 'An entry needs at least two lines with amounts.');
            }

            $entry = JournalEntry::create([
                'number' => (int) JournalEntry::max('number') + 1,
                'date' => $date,
                'memo' => $memo,
                'source_type' => $source ? class_basename($source) : null,
                'source_id' => $source?->getKey(),
                'reverses_id' => $reverses,
                'user_id' => auth()->id(),
                'memo_kind' => $kind,
            ]);
            $entry->lines()->createMany($rows);

            return $entry;
        });
    }

    public function reverse(JournalEntry $entry, string|CarbonInterface $date, ?Model $source = null): JournalEntry
    {
        if (JournalEntry::where('reverses_id', $entry->id)->exists()) {
            $this->fail('entry', 'This entry has already been reversed.');
        }

        return $this->post($date, "Reversal of #{$entry->number}: {$entry->memo}", $entry->lines->map(fn ($l) => [
            'account' => $l->account_id, 'cycle_id' => $l->cycle_id, 'debit' => $l->credit, 'credit' => $l->debit,
        ])->all(), $source, $entry->id);
    }

    /** Money in or out that needs no invoice. */
    public function cash(string $direction, string $date, int $categoryId, int $cashId, float $amount, string $memo, ?int $cycleId = null): JournalEntry
    {
        [$debit, $credit] = $direction === 'in' ? [$cashId, $categoryId] : [$categoryId, $cashId];

        return $this->post($date, $memo, [
            ['account' => $debit, 'debit' => $amount, 'cycle_id' => $cycleId],
            ['account' => $credit, 'credit' => $amount, 'cycle_id' => $cycleId],
        ], kind: 'cash');
    }

    public function totals(Invoice $invoice): void
    {
        $lines = $invoice->lines()->get();
        $subtotal = $lines->sum(fn ($l) => round($l->quantity * $l->unit_price, 2));
        $tax = $lines->sum(fn ($l) => round(round($l->quantity * $l->unit_price, 2) * $l->tax_rate / 100, 2));
        $invoice->update(['subtotal' => $subtotal, 'tax' => $tax, 'total' => round($subtotal + $tax, 2)]);
    }

    public function postInvoice(Invoice $invoice, bool $overrideWithdrawal = false): JournalEntry
    {
        return DB::transaction(function () use ($invoice, $overrideWithdrawal) {
            $invoice = Invoice::lockForUpdate()->findOrFail($invoice->id);
            if ($invoice->status !== 'draft') {
                $this->fail('status', 'Only a draft can be posted.');
            }
            $this->totals($invoice);
            $sale = $invoice->direction === 'sale';
            $lines = $invoice->lines()->with('item')->get();
            if ($lines->isEmpty() || $invoice->total <= 0) {
                $this->fail('lines', 'Add at least one line with a value before posting.');
            }
            if ($sale && ! $overrideWithdrawal) {
                $this->guardWithdrawal($invoice, $lines);
            }

            $main = $sale ? 'credit' : 'debit';
            $journal = [];
            $total = 0;
            foreach ($lines as $line) {
                $net = round($line->quantity * $line->unit_price, 2);
                $base = round($net * $invoice->exchange_rate, 2);
                $tax = round(round($net * $line->tax_rate / 100, 2) * $invoice->exchange_rate, 2);
                $total += $base + $tax;
                $stocked = ! $sale && $line->item;
                $journal[] = ['account' => $stocked ? '1200' : $line->account_id, $main => $base, 'cycle_id' => $stocked ? null : $line->cycle_id, 'memo' => $line->description];
                $journal[] = ['account' => $sale ? '2100' : '1300', $main => $tax];
            }
            $journal[] = ['account' => $sale ? '1100' : '2000', $sale ? 'debit' : 'credit' => $total];

            $entry = $this->post($invoice->date, ($sale ? 'Sale ' : 'Purchase ').$invoice->number.': '.$invoice->contact->name, $journal, $invoice);

            foreach ($lines->filter->item as $line) {
                app(Stock::class)->move(
                    $line->item, $sale ? 'sale' : 'purchase', $sale ? -$line->quantity : $line->quantity, $invoice->date,
                    $sale ? null : round($line->quantity * $line->unit_price, 2) * $invoice->exchange_rate / $line->quantity,
                    $line->cycle_id, "{$invoice->direction} {$invoice->number}"
                );
            }
            $invoice->update(['status' => 'posted']);

            return $entry;
        });
    }

    /** Stops produce, meat, milk or eggs being sold inside a withdrawal period. */
    private function guardWithdrawal(Invoice $invoice, \Illuminate\Support\Collection $lines): void
    {
        $cycleIds = $lines->pluck('cycle_id')->filter()->unique()->all();
        // Milk and eggs have their own waiting time. Dipped cows may not be slaughtered for a week, but can be milked.
        $codes = Account::whereIn('id', $lines->pluck('account_id'))->pluck('code', 'id');
        $milkOnly = $lines->filter(fn ($l) => $l->cycle_id)->groupBy('cycle_id')->map(fn ($g) => $g->every(fn ($l) => in_array($codes[$l->account_id] ?? '', ['4020', '4030'], true)));
        $days = fn (Treatment $t) => ($milkOnly[$t->cycle_id ?? $t->animal?->cycle_id] ?? false) ? $t->milk_egg_withdrawal_days : $t->withdrawal_days;
        $open = Treatment::with('animal')->where('date', '<=', $invoice->date)
            ->where(fn ($q) => $q->whereIn('cycle_id', $cycleIds)
                ->orWhereHas('animal', fn ($a) => $a->whereIn('cycle_id', $cycleIds)))
            ->get()
            ->first(fn ($t) => $t->date->copy()->addDays($days($t))->gt($invoice->date));
        if ($open) {
            $clear = $open->date->copy()->addDays($days($open));
            $this->fail('withdrawal', "{$open->product} given on {$open->date->format('j M')} is still in its withdrawal period until {$clear->format('j M Y')}. "
                .'Remove the affected animals or produce from this sale, or confirm that they are not included.');
        }
    }

    public function pay(Invoice $invoice, string $date, float $amount, int $cashId, float $rate = 1, ?string $reference = null): Payment
    {
        return DB::transaction(function () use ($invoice, $date, $amount, $cashId, $rate, $reference) {
            $invoice = Invoice::lockForUpdate()->findOrFail($invoice->id);
            $due = round($invoice->total - $invoice->paid, 2);
            if ($invoice->status !== 'posted') {
                $this->fail('amount', 'Only a posted, unpaid invoice can take a payment.');
            }
            if ($amount <= 0 || round($amount, 2) > $due) {
                $this->fail('amount', 'Enter an amount between 0.01 and '.number_format($due, 2).'.');
            }
            $sale = $invoice->direction === 'sale';
            $control = $this->account($sale ? '1100' : '2000');
            $final = round($amount, 2) === $due;
            // The last payment clears the exact remaining balance, so no rounding cents are left behind.
            $cleared = $final ? $this->openBalance($invoice, $control) : round($amount * $invoice->exchange_rate, 2);
            $cash = round($amount * $rate, 2);

            $payment = Payment::create(['invoice_id' => $invoice->id, 'account_id' => $cashId, 'date' => $date, 'amount' => $amount, 'exchange_rate' => $rate, 'reference' => $reference]);
            $gain = round($sale ? $cash - $cleared : $cleared - $cash, 2);
            $this->post($date, ($sale ? 'Receipt for ' : 'Payment of ').$invoice->number, [
                ['account' => $cashId, $sale ? 'debit' : 'credit' => $cash],
                ['account' => $control->id, $sale ? 'credit' : 'debit' => $cleared],
                ['account' => '4300', $gain >= 0 ? 'credit' : 'debit' => abs($gain)],
            ], $payment);
            $invoice->update(['paid' => round($invoice->paid + $amount, 2), 'status' => $final ? 'paid' : 'posted']);

            return $payment;
        });
    }

    private function openBalance(Invoice $invoice, Account $control): float
    {
        $sum = fn (string $type, $ids) => JournalLine::where('account_id', $control->id)
            ->whereHas('entry', fn ($q) => $q->where('source_type', $type)->whereIn('source_id', $ids))
            ->selectRaw('COALESCE(SUM(debit - credit), 0) AS balance')->value('balance');

        return round(abs($sum('Invoice', [$invoice->id]) + $sum('Payment', $invoice->payments()->pluck('id'))), 2);
    }

    public function voidInvoice(Invoice $invoice): void
    {
        DB::transaction(function () use ($invoice) {
            $invoice = Invoice::lockForUpdate()->findOrFail($invoice->id);
            if ($invoice->status !== 'posted' || $invoice->paid > 0) {
                $this->fail('status', 'Only a posted invoice with no payments can be voided.');
            }
            foreach (JournalEntry::where('source_type', 'Invoice')->where('source_id', $invoice->id)->whereNull('reverses_id')->get() as $entry) {
                $this->reverse($entry, now(), $invoice);
            }
            app(Stock::class)->undo("{$invoice->direction} {$invoice->number}");
            $invoice->update(['status' => 'void']);
        });
    }

    /** Buys an asset and puts it on the balance sheet. */
    public function acquireAsset(array $data, int $paidFromId): FixedAsset
    {
        return DB::transaction(function () use ($data, $paidFromId) {
            $asset = FixedAsset::create($data);
            $this->post($asset->acquired_on, "Bought {$asset->name}", [
                ['account' => '1500', 'debit' => $asset->cost], ['account' => $paidFromId, 'credit' => $asset->cost],
            ], $asset);

            return $asset;
        });
    }

    /** Straight-line depreciation for every full month up to $to. Safe to run twice. */
    public function depreciate(string $to): float
    {
        return DB::transaction(function () use ($to) {
            $to = Carbon::parse($to)->endOfMonth()->startOfDay();
            $total = 0;
            foreach (FixedAsset::lockForUpdate()->get() as $asset) {
                $from = ($asset->depreciated_to ?? $asset->acquired_on)->copy()->startOfMonth();
                $months = max(0, ($to->year - $from->year) * 12 + $to->month - $from->month + ($asset->depreciated_to ? 0 : 1));
                $base = $asset->cost - $asset->salvage_value;
                $charge = round(min($months * $base / max(1, $asset->life_months), $base - $asset->accumulated_depreciation), 2);
                if ($charge <= 0) {
                    continue;
                }
                $asset->update(['accumulated_depreciation' => $asset->accumulated_depreciation + $charge, 'depreciated_to' => $to]);
                $total += $charge;
            }
            if ($total > 0) {
                $this->post($to, 'Depreciation to '.$to->format('M Y'), [['account' => '6030', 'debit' => $total], ['account' => '1590', 'credit' => $total]]);
            }

            return round($total, 2);
        });
    }

    /** Accrues all unposted work logs up to a date, charged to the cycle worked on. */
    public function accrueWages(string $to): float
    {
        return DB::transaction(function () use ($to) {
            $logs = WorkLog::where('posted', false)->whereDate('date', '<=', $to)->lockForUpdate()->get();
            if ($logs->isEmpty()) {
                $this->fail('to', 'There is no unposted work up to that date.');
            }
            $lines = $logs->groupBy('cycle_id')->map(fn ($g) => ['account' => '5070', 'debit' => $g->sum('amount'), 'cycle_id' => $g->first()->cycle_id])->values()->all();
            $total = round($logs->sum('amount'), 2);
            $this->post($to, 'Wages to '.Carbon::parse($to)->format('j M Y'), [...$lines, ['account' => '2200', 'credit' => $total]]);
            WorkLog::whereIn('id', $logs->modelKeys())->update(['posted' => true]);

            return $total;
        });
    }

    /** Moves a cycle's biological asset to its new fair value (IAS 41 style). */
    public function revalue(int $cycleId, string $date, float $value, ?string $basis): Valuation
    {
        return DB::transaction(function () use ($cycleId, $date, $value, $basis) {
            $carried = (float) JournalLine::where('cycle_id', $cycleId)->where('account_id', $this->account('1400')->id)
                ->selectRaw('COALESCE(SUM(debit - credit), 0) AS balance')->value('balance');
            $change = round($value - $carried, 2);
            $valuation = Valuation::create(['cycle_id' => $cycleId, 'date' => $date, 'fair_value' => $value, 'basis' => $basis]);
            if ($change != 0.0) {
                $this->post($date, 'Fair value of growing stock', [
                    ['account' => '1400', $change > 0 ? 'debit' : 'credit' => abs($change), 'cycle_id' => $cycleId],
                    ['account' => '4200', $change > 0 ? 'credit' : 'debit' => abs($change), 'cycle_id' => $cycleId],
                ], $valuation);
            }

            return $valuation;
        });
    }

    private function fail(string $key, string $message): never
    {
        throw ValidationException::withMessages([$key => $message]);
    }
}
