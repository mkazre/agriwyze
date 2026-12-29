<?php

namespace App\Services;

use App\Models\Account;
use App\Models\BankLine;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\JournalLine;
use App\Models\Payment;
use App\Models\RecurringInvoice;
use App\Models\Worker;
use App\Support\Access;
use App\Support\Hq;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/** Credit notes, repeating invoices, bank statements and the cash forecast. */
class Books
{
    public function __construct(private Ledger $ledger, private Reports $reports) {}

    // ---- Credit notes ---------------------------------------------------------
    /** Takes goods or an error off an unpaid invoice. Returned stock goes back at the cost it left at. */
    public function credit(Invoice $invoice, InvoiceLine $line, float $quantity, string $date, string $reason, bool $restock): Payment
    {
        return DB::transaction(function () use ($invoice, $line, $quantity, $date, $reason, $restock) {
            $invoice = Invoice::lockForUpdate()->findOrFail($invoice->id);
            $fail = fn ($m) => throw ValidationException::withMessages(['credit' => $m]);
            if ($invoice->status !== 'posted') {
                $fail('Only a posted invoice with money still owing can be credited.');
            }
            $before = (float) Payment::where('invoice_id', $invoice->id)->where('kind', 'credit')->where('reference', 'like', "#{$line->id} %")->get()->sum(fn ($p) => (float) strtok(substr($p->reference, strlen("#{$line->id} ")), ' '));
            if ($quantity <= 0 || $quantity > round($line->quantity - $before, 3)) {
                $fail('You can credit at most '.round($line->quantity - $before, 3).' of this line.');
            }
            $net = round($quantity * $line->unit_price, 2);
            $tax = round($net * $line->tax_rate / 100, 2);
            $due = round($invoice->total - $invoice->paid, 2);
            if (round($net + $tax, 2) > $due) {
                $fail('Only '.number_format($due, 2).' is still owing on this invoice.');
            }
            $sale = $invoice->direction === 'sale';
            $rate = $invoice->exchange_rate;
            $stocked = ! $sale && $line->item_id;
            if ($stocked && ! $restock) {
                $fail('Credit for goods you bought takes them out of stock. Tick the stock box.');
            }
            $account = $stocked ? $this->ledger->account('1200') : Account::findOrFail($line->account_id);
            $control = $this->ledger->account($sale ? '1100' : '2000');
            $baseNet = round($net * $rate, 2);
            $baseTax = round($tax * $rate, 2);
            $pay = Payment::create(['invoice_id' => $invoice->id, 'account_id' => $account->id, 'date' => $date, 'amount' => $net + $tax, 'exchange_rate' => $rate, 'kind' => 'credit', 'reference' => "#{$line->id} {$quantity} {$reason}"]);
            $this->ledger->post($date, "Credit on {$invoice->number}: {$reason}", [
                ['account' => $account->id, $sale ? 'debit' : 'credit' => $baseNet, 'cycle_id' => $stocked ? null : $line->cycle_id],
                ['account' => $sale ? '2100' : '1300', $sale ? 'debit' : 'credit' => $baseTax],
                ['account' => $control->id, $sale ? 'credit' : 'debit' => round($baseNet + $baseTax, 2)],
            ], $pay);
            if ($restock && $line->item) {
                $this->returnStock($line, $sale ? $quantity : -$quantity, $date, "{$invoice->direction} {$invoice->number}", $sale ? null : $line->unit_price * $rate);
            }
            $paid = round($invoice->paid + $net + $tax, 2);
            $invoice->update(['paid' => $paid, 'status' => $paid >= $invoice->total ? 'paid' : 'posted']);

            return $pay;
        });
    }

    private function returnStock(InvoiceLine $line, float $quantity, string $date, string $note, ?float $cost): void
    {
        $left = \App\Models\StockMovement::where('note', $note)->where('item_id', $line->item_id)->first();
        $cost ??= (float) ($left->unit_cost ?? $line->item->average_cost);
        $item = \App\Models\Item::lockForUpdate()->findOrFail($line->item_id);
        $after = round($item->on_hand + $quantity, 3);
        if ($after < 0) {
            throw ValidationException::withMessages(['credit' => 'These goods have already been used, so they cannot go back.']);
        }
        $value = max(0, $item->on_hand * $item->average_cost + $quantity * $cost);
        $item->update(['on_hand' => $after, 'average_cost' => $after > 0 ? $value / $after : 0]);
        \App\Models\StockMovement::create(['item_id' => $item->id, 'cycle_id' => $line->cycle_id, 'date' => $date, 'kind' => 'return', 'quantity' => $quantity, 'unit_cost' => $cost, 'note' => "Return on {$note}"]);
        if ($quantity > 0 && ($v = round($quantity * $cost, 2)) > 0) {
            $this->ledger->post($date, "Returned to stock: {$item->name}", [['account' => '1200', 'debit' => $v], ['account' => '5200', 'credit' => $v, 'cycle_id' => $line->cycle_id]]);
        }
    }

    // ---- Repeating invoices ---------------------------------------------------
    public function repeat(RecurringInvoice $r): void
    {
        for ($i = 0; $r->active && $r->next_on->lte(today()) && $i < 60; $i++) {
            if ($r->ends_on && $r->next_on->gt($r->ends_on)) {
                $r->update(['active' => false]);
                break;
            }
            DB::transaction(function () use ($r) {
                $old = $r->invoice()->with('lines')->firstOrFail();
                $days = (int) $old->date->diffInDays($old->due_on);
                $new = Invoice::create($old->only('direction', 'contact_id', 'currency', 'exchange_rate', 'notes') + ['number' => $old->number.'-'.$r->next_on->format('ymd'), 'date' => $r->next_on, 'due_on' => $r->next_on->copy()->addDays($days)]);
                $new->lines()->createMany($old->lines->map(fn ($l) => $l->only('description', 'quantity', 'unit_price', 'tax_rate', 'account_id', 'item_id', 'cycle_id'))->all());
                $this->ledger->totals($new);
                if ($r->post) {
                    $this->ledger->postInvoice($new->fresh());
                }
                $r->update(['next_on' => RecurringInvoice::step($r->next_on, $r->every), 'problem' => null]);
            });
        }
    }

    /** Every farm, every day. One farm's problem never stops the others. */
    public function repeatAll(): void
    {
        foreach (RecurringInvoice::withoutGlobalScope('farm')->with('farm.subscription.package')->where('active', true)->whereDate('next_on', '<=', today())->get() as $r) {
            if ($r->farm->kind !== 'platform' && in_array($r->farm->subscription?->state() ?? 'ended', ['ended', 'suspended'], true)) {
                continue;
            }
            try {
                Hq::as($r->farm, fn () => $this->repeat($r));
            } catch (ValidationException $e) {
                $r->update(['problem' => mb_substr(collect($e->errors())->flatten()->first(), 0, 250)]);
            } catch (\Throwable $e) {
                Log::error('Repeating invoice failed', ['id' => $r->id, 'error' => $e->getMessage()]);
                $r->update(['problem' => 'This could not be written. Open the invoice and check it.']);
            }
        }
    }

    // ---- Bank statements ------------------------------------------------------
    /** Reads a CSV with a heading row. Knows the common names banks use. Returns [added, skipped]. */
    public function import(Account $account, string $csv): array
    {
        $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv);
        if (! mb_check_encoding($csv, 'UTF-8')) {
            $csv = mb_convert_encoding($csv, 'UTF-8', 'Windows-1252');
        }
        $lines = preg_split('/\r\n|\r|\n/', trim($csv));
        $sep = collect([',', ';', "\t"])->sortByDesc(fn ($s) => substr_count($lines[0] ?? '', $s))->first();
        $map = null;
        $rows = [];
        $names = ['date' => '/^(transaction |value |posting |book(ing)? )?date/', 'text' => '/desc|narrat|detail|particular|reference|memo/', 'amount' => '/^(transaction )?amount/', 'in' => '/credit|money in|deposit|paid in/', 'out' => '/debit|money out|withdraw|paid out/'];
        foreach ($lines as $n => $raw) {
            $cells = array_map('trim', str_getcsv($raw, $sep, '"', ''));
            if (! $map) {
                $try = [];
                foreach ($names as $k => $re) {
                    foreach ($cells as $i => $c) {
                        if (! isset($try[$k]) && preg_match($re, strtolower($c))) {
                            $try[$k] = $i;
                        }
                    }
                }
                if (isset($try['date']) && (isset($try['amount']) || isset($try['in']) || isset($try['out']))) {
                    $map = $try;
                }

                continue;
            }
            $num = function (?string $v): float {
                $v = str_replace([' ', '$', "\u{a0}"], '', (string) $v);
                $neg = str_starts_with($v, '(') || str_contains($v, '-') || preg_match('/dr$/i', $v);
                $v = preg_replace('/[^0-9.]/', '', preg_match('/,\d{1,2}$/', $v) && ! str_contains($v, '.') ? str_replace(',', '.', $v) : $v);

                return ($neg ? -1 : 1) * (float) $v;
            };
            $amount = isset($map['amount']) ? $num($cells[$map['amount']] ?? '') : abs($num($cells[$map['in'] ?? -1] ?? '')) - abs($num($cells[$map['out'] ?? -1] ?? ''));
            $date = $this->date($cells[$map['date']] ?? '');
            if ($date && round($amount, 2) != 0) {
                $rows[] = ['date' => $date, 'amount' => round($amount, 2), 'description' => mb_substr($cells[$map['text'] ?? -1] ?? '', 0, 250) ?: 'No description'];
            }
        }
        if (! $map || ! $rows) {
            throw ValidationException::withMessages(['file' => 'No lines could be read. The file needs a heading row with Date, Description, and either Amount or Debit and Credit.']);
        }
        if (count($rows) > 2000) {
            throw ValidationException::withMessages(['file' => 'Load at most 2,000 lines at a time.']);
        }
        $added = 0;
        $same = [];
        DB::transaction(function () use ($rows, $account, &$added, &$same) {
            foreach ($rows as $r) {
                // Two equal payments on one day are both kept; loading the file again adds nothing.
                $key = implode('|', $r);
                $same[$key] = ($same[$key] ?? 0) + 1;
                $hash = hash('sha256', $key.'|'.$same[$key]);
                if (! BankLine::where('account_id', $account->id)->where('hash', $hash)->exists()) {
                    BankLine::create($r + ['account_id' => $account->id, 'hash' => $hash]);
                    $added++;
                }
            }
        });
        $this->match($account);

        return [$added, count($rows) - $added];
    }

    private function date(string $v): ?string
    {
        $v = trim($v);
        foreach (['Y-m-d', 'Y/m/d', 'd/m/Y', 'd-m-Y', 'd.m.Y', 'd M Y', 'd-M-Y', 'd M y', 'd-M-y', 'd/m/y', 'Ymd'] as $f) {
            $d = \DateTime::createFromFormat("!$f", $v);
            if ($d && ! (\DateTime::getLastErrors()['warning_count'] ?? 0)) {
                return $d->format('Y-m-d');
            }
        }

        return null;
    }

    private function open(Account $account): Collection
    {
        $used = BankLine::whereNotNull('journal_line_id')->pluck('journal_line_id');

        return JournalLine::with('entry')->where('account_id', $account->id)->whereNull('reconciled_on')->whereHas('entry')->whereNotIn('id', $used)->get();
    }

    /** Links a line only when exactly one entry has the same amount within five days. Anything doubtful is left for a person. */
    public function match(Account $account): int
    {
        $open = $this->open($account);
        $done = 0;
        foreach (BankLine::where('account_id', $account->id)->whereNull('journal_line_id')->where('ignored', false)->orderBy('date')->get() as $b) {
            $fit = $open->filter(fn ($j) => round($j->debit - $j->credit, 2) === $b->amount && abs($j->entry->date->diffInDays($b->date)) <= 5);
            if ($fit->count() === 1) {
                $b->update(['journal_line_id' => $fit->first()->id]);
                $open = $open->reject(fn ($j) => $j->id === $fit->first()->id);
                $done++;
            }
        }

        return $done;
    }

    /** For each open bank line: entries it could be, and the account similar lines went to before. */
    public function suggest(Collection $lines, Account $account): array
    {
        $open = $this->open($account);
        $past = BankLine::with('match.entry.lines')->where('account_id', $account->id)->whereNotNull('journal_line_id')->latest('id')->take(400)->get();
        $words = fn ($t) => collect(preg_split('/[^a-z]+/', strtolower($t)))->filter(fn ($w) => strlen($w) > 3)->unique();
        $out = [];
        foreach ($lines as $b) {
            $mine = $words($b->description);
            $like = $past->filter(fn ($p) => ($p->amount > 0) === ($b->amount > 0))->map(fn ($p) => [$p, $words($p->description)->intersect($mine)->count()])->filter(fn ($x) => $x[1] > 0)->sortByDesc(1)->first();
            $other = $like ? $like[0]->match?->entry?->lines->firstWhere('account_id', '!=', $account->id)?->account_id : null;
            $out[$b->id] = ['entries' => $open->filter(fn ($j) => round($j->debit - $j->credit, 2) === $b->amount)->sortBy(fn ($j) => abs($j->entry->date->diffInDays($b->date)))->take(5)->values(), 'account' => $other];
        }

        return $out;
    }

    public function resolve(BankLine $b, string $action, array $d): void
    {
        DB::transaction(function () use ($b, $action, $d) {
            if ($action === 'ignore') {
                $b->update(['ignored' => ! $b->ignored]);

                return;
            }
            if ($action === 'link') {
                $j = $this->open($b->account)->firstWhere('id', (int) $d['entry']);
                if (! $j || round($j->debit - $j->credit, 2) !== $b->amount) {
                    throw ValidationException::withMessages(['entry' => 'That entry is not for the same amount.']);
                }
                $b->update(['journal_line_id' => $j->id]);

                return;
            }
            if ($b->journal_line_id) {
                throw ValidationException::withMessages(['entry' => 'This line is already matched.']);
            }
            $e = $this->ledger->cash($b->amount > 0 ? 'in' : 'out', $b->date->toDateString(), (int) $d['account_id'], $b->account_id, abs($b->amount), $b->description, isset($d['cycle_id']) ? (int) $d['cycle_id'] : null);
            $b->update(['journal_line_id' => $e->lines->firstWhere('account_id', $b->account_id)->id]);
        });
    }

    // ---- Cash forecast --------------------------------------------------------
    /** Ninety days of cash from what is already known: money owed both ways, repeating invoices, wages and recent habits. */
    public function forecast(int $days = 90): array
    {
        $cash = round($this->reports->balances(null, null)->where('group', 'cash')->sum('balance'), 2);
        $flows = [];
        $add = function ($date, string $what, float $amount, string $kind) use (&$flows, $days) {
            $date = Carbon::parse($date)->max(today());
            if ($amount != 0.0 && $date->lte(today()->addDays($days))) {
                $flows[] = ['date' => $date->toDateString(), 'what' => $what, 'amount' => round($amount, 2), 'kind' => $kind];
            }
        };
        foreach (Invoice::with('contact')->where('status', 'posted')->get() as $i) {
            $sign = $i->direction === 'sale' ? 1 : -1;
            // Money already late is expected in two weeks, not today.
            $add($i->due_on->isPast() && $sign > 0 ? today()->addDays(14) : $i->due_on, "{$i->number}, {$i->contact->name}", $sign * ($i->total - $i->paid) * $i->exchange_rate, 'known');
        }
        foreach (RecurringInvoice::with('invoice.contact')->where('active', true)->get() as $r) {
            $gap = (int) $r->invoice->date->diffInDays($r->invoice->due_on);
            for ($d = $r->next_on->copy(), $n = 0; $d->lte(today()->addDays($days)) && (! $r->ends_on || $d->lte($r->ends_on)) && $n < 100; $d = RecurringInvoice::step($d, $r->every), $n++) {
                $add($d->copy()->addDays($gap), "Repeats: {$r->invoice->contact->name}", ($r->invoice->direction === 'sale' ? 1 : -1) * $r->invoice->total * $r->invoice->exchange_rate, 'known');
            }
        }
        $wages = -round($this->reports->balances(null, null)->firstWhere('code', '2200')?->balance ?? 0, 2) + (float) \App\Models\WorkLog::where('posted', false)->sum('amount');
        $add(today()->endOfMonth(), 'Wages owed', -max(0, $wages), 'known');
        $monthly = (float) Worker::where('active', true)->where('pay_basis', 'month')->sum('rate');
        for ($m = 1; $m <= 3; $m++) {
            $add(today()->startOfMonth()->addMonths($m)->endOfMonth(), 'Monthly wages', -$monthly, 'known');
        }
        // Small costs paid in cash, from the last 60 days. Invoiced and one-off items are left out.
        $since = today()->subDays(60);
        $habit = (float) JournalLine::whereHas('entry', fn ($q) => $q->where('memo_kind', 'cash')->whereDate('date', '>=', $since))->whereHas('account', fn ($q) => $q->where('type', 'expense'))->sum('debit') / 60 * 7;
        for ($w = 1; $w * 7 <= $days; $w++) {
            $add(today()->addDays($w * 7), 'Usual weekly costs', -$habit, 'estimate');
        }
        usort($flows, fn ($a, $b) => $a['date'] <=> $b['date']);
        $points = [['x' => today()->format('j M'), 'y' => $cash]];
        $balance = $cash;
        $low = ['date' => today()->toDateString(), 'amount' => $cash];
        $cliff = $cash < 0 ? today()->toDateString() : null;
        foreach (collect($flows)->groupBy('date') as $date => $rows) {
            $balance = round($balance + $rows->sum('amount'), 2);
            $points[] = ['x' => Carbon::parse($date)->format('j M'), 'y' => $balance];
            if ($balance < $low['amount']) {
                $low = ['date' => $date, 'amount' => $balance];
            }
            if ($balance < 0) {
                $cliff ??= $date;
            }
        }

        return ['cash' => $cash, 'end' => $balance, 'low' => $low, 'cliff' => $cliff, 'flows' => $flows, 'points' => $points, 'habit' => round($habit, 2)];
    }
}
