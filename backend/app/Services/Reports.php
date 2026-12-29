<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Invoice;
use App\Models\JournalLine;
use App\Models\Cycle;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Read-only financial reports, all derived from journal lines. */
class Reports
{
    /** Accounts with debit, credit and signed (debit minus credit) balance. */
    public function balances(?string $from, ?string $to, ?int $cycleId = null): Collection
    {
        $sums = $this->lines($from, $to)
            ->when($cycleId, fn ($q) => $q->where('journal_lines.cycle_id', $cycleId))
            ->groupBy('account_id')->selectRaw('account_id, SUM(debit) AS debit, SUM(credit) AS credit')
            ->toBase()->get()->keyBy('account_id');

        return Account::orderBy('code')->get()->map(function ($a) use ($sums) {
            $a->total_debit = round((float) ($sums[$a->id]->debit ?? 0), 2);
            $a->total_credit = round((float) ($sums[$a->id]->credit ?? 0), 2);
            $a->balance = round($a->total_debit - $a->total_credit, 2);

            return $a;
        });
    }

    private function lines(?string $from, ?string $to)
    {
        return JournalLine::query()->whereHas('entry', fn ($q) => $q
            ->when($from, fn ($q) => $q->whereDate('date', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('date', '<=', $to)));
    }

    public function profitAndLoss(?string $from, ?string $to, ?int $cycleId = null): array
    {
        $rows = $this->balances($from, $to, $cycleId)->filter(fn ($a) => $a->balance != 0);
        $income = $rows->where('type', 'income')->each(fn ($a) => $a->amount = -$a->balance)->values();
        $expense = $rows->where('type', 'expense')->each(fn ($a) => $a->amount = $a->balance)->values();
        $direct = $expense->where('group', 'direct')->values();
        $overhead = $expense->where('group', '!=', 'direct')->values();
        $gross = round($income->sum('amount') - $direct->sum('amount'), 2);

        return compact('income', 'direct', 'overhead') + [
            'total_income' => round($income->sum('amount'), 2),
            'total_cost' => round($expense->sum('amount'), 2),
            'gross' => $gross,
            'net' => round($gross - $overhead->sum('amount'), 2),
        ];
    }

    public function balanceSheet(string $asOf): array
    {
        $rows = $this->balances(null, $asOf)->filter(fn ($a) => $a->balance != 0);
        $of = fn (string $type, int $sign) => $rows->where('type', $type)->each(fn ($a) => $a->amount = $sign * $a->balance)->values();
        $assets = $of('asset', 1);
        $liabilities = $of('liability', -1);
        $equity = $of('equity', -1);
        $earnings = round(-$rows->whereIn('type', ['income', 'expense'])->sum('balance'), 2);

        return compact('assets', 'liabilities', 'equity', 'earnings') + [
            'total_assets' => round($assets->sum('amount'), 2),
            'total_claims' => round($liabilities->sum('amount') + $equity->sum('amount') + $earnings, 2),
        ];
    }

    /** Direct-method cash flow: what each cash movement was for. */
    public function cashFlow(string $from, string $to): array
    {
        $cash = Account::where('group', 'cash')->pluck('id');
        $entries = $this->lines($from, $to)->whereIn('account_id', $cash)->pluck('journal_entry_id')->unique();
        $sections = ['operating' => [], 'investing' => [], 'financing' => []];
        foreach (JournalLine::with('account')->whereIn('journal_entry_id', $entries)->whereNotIn('account_id', $cash)->get() as $line) {
            $section = match (true) {
                $line->account->group === 'fixed' => 'investing',
                in_array($line->account->group, ['loan', 'capital'], true) => 'financing',
                default => 'operating',
            };
            $sections[$section][$line->account->name] = round(($sections[$section][$line->account->name] ?? 0) + $line->credit - $line->debit, 2);
        }
        $dayBefore = Carbon::parse($from)->subDay()->toDateString();
        $total = fn (?string $to) => round($this->balances(null, $to)->where('group', 'cash')->sum('balance'), 2);

        return ['sections' => $sections, 'opening' => $total($dayBefore), 'closing' => $total($to)];
    }

    public function aged(string $direction): Collection
    {
        return Invoice::with('contact')->where('direction', $direction)->where('status', 'posted')->get()
            ->groupBy('contact_id')->map(function ($invoices) {
                $row = ['contact' => $invoices->first()->contact->name, 'current' => 0, '1-30' => 0, '31-60' => 0, '61-90' => 0, '90+' => 0, 'total' => 0];
                foreach ($invoices as $i) {
                    $due = round(($i->total - $i->paid) * $i->exchange_rate, 2);
                    $late = (int) $i->due_on->diffInDays(today(), false);
                    $row[$late <= 0 ? 'current' : ($late <= 30 ? '1-30' : ($late <= 60 ? '31-60' : ($late <= 90 ? '61-90' : '90+')))] += $due;
                    $row['total'] += $due;
                }

                return $row;
            })->sortByDesc('total')->values();
    }

    public function vat(string $from, string $to): array
    {
        $b = $this->balances($from, $to)->keyBy('code');

        return ['output' => -$b['2100']->balance, 'input' => $b['1300']->balance, 'due' => round(-$b['2100']->balance - $b['1300']->balance, 2)];
    }

    public function ledger(int $accountId, string $from, string $to): array
    {
        $opening = (float) $this->lines(null, Carbon::parse($from)->subDay()->toDateString())->where('account_id', $accountId)->selectRaw('COALESCE(SUM(debit - credit),0) AS b')->value('b');
        $lines = $this->lines($from, $to)->with(['entry', 'cycle'])->where('account_id', $accountId)->get()->sortBy(fn ($l) => [$l->entry->date, $l->entry->number])->values();

        return compact('opening', 'lines');
    }

    /** Which enterprises make money: income, direct cost and margin for each cycle. */
    public function enterpriseMargins(?string $from, ?string $to): Collection
    {
        $sums = $this->lines($from, $to)->join('accounts', 'accounts.id', '=', 'journal_lines.account_id')
            ->whereNotNull('journal_lines.cycle_id')->whereIn('accounts.type', ['income', 'expense'])
            ->groupBy('journal_lines.cycle_id', 'accounts.type')
            ->selectRaw('journal_lines.cycle_id, accounts.type, SUM(credit - debit) AS amount')->toBase()->get()->groupBy('cycle_id');

        return Cycle::whereIn('id', $sums->keys())->get()->map(function ($c) use ($sums) {
            $c->income = round((float) $sums[$c->id]->where('type', 'income')->sum('amount'), 2);
            $c->cost = round(-(float) $sums[$c->id]->where('type', 'expense')->sum('amount'), 2);
            $c->margin = round($c->income - $c->cost, 2);

            return $c;
        })->sortByDesc('margin')->values();
    }

    /** Income and cost by month for the dashboard. */
    public function monthly(int $months = 6): Collection
    {
        $start = now()->startOfMonth()->subMonths($months - 1);
        $lines = $this->lines($start->toDateString(), null)->with(['entry', 'account'])->whereHas('account', fn ($q) => $q->whereIn('type', ['income', 'expense']))->get();

        return collect(range(0, $months - 1))->map(function ($i) use ($start, $lines) {
            $m = $start->copy()->addMonths($i);
            $in = $lines->filter(fn ($l) => $l->entry->date->isSameMonth($m));

            return [
                'label' => $m->format('M'),
                'income' => round($in->filter(fn ($l) => $l->account->type === 'income')->sum(fn ($l) => $l->credit - $l->debit), 2),
                'cost' => round($in->filter(fn ($l) => $l->account->type === 'expense')->sum(fn ($l) => $l->debit - $l->credit), 2),
            ];
        });
    }
}
