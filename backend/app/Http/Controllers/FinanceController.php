<?php

namespace App\Http\Controllers;

use App\Models;
use App\Models\Account;
use App\Models\Cycle;
use App\Models\Invoice;
use App\Services\Ledger;
use App\Services\Live\Rates;
use App\Services\Reports;
use App\Support\CurrentFarm;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class FinanceController extends Controller
{
    public function __construct(private Ledger $ledger, private Reports $reports, private CurrentFarm $current) {}

    private function lookups(): array
    {
        return ['accounts' => Account::where('active', true)->orderBy('code')->get(), 'cycles' => Cycle::where('status', 'active')->orderBy('name')->get()];
    }

    public function index()
    {
        return view('finance.index', $this->lookups() + [
            'balances' => $this->reports->balances(null, null), 'entries' => Models\JournalEntry::with('lines.account')->latest('id')->take(12)->get(),
            'due' => Invoice::with('contact')->where('status', 'posted')->orderBy('due_on')->take(10)->get(),
        ]);
    }

    private function cashRule(): array
    {
        return ['required', Rule::exists('accounts', 'id')->where('farm_id', $this->current->id())->where('group', 'cash')];
    }

    public function cash(Request $request)
    {
        $data = $request->validate([
            'direction' => 'required|in:in,out', 'date' => 'required|date|before_or_equal:today', 'account_id' => ['required', CurrentFarm::owns(Account::class)], 'cash_id' => $this->cashRule(),
            'amount' => 'required|numeric|min:0.01', 'memo' => 'required|string|max:255', 'cycle_id' => ['nullable', CurrentFarm::owns(Cycle::class)],
        ]);
        app(\App\Support\Access::class)->need('cash_entries');
        $this->ledger->cash($data['direction'], $data['date'], (int) $data['account_id'], (int) $data['cash_id'], (float) $data['amount'], $data['memo'], isset($data['cycle_id']) ? (int) $data['cycle_id'] : null);

        return back()->with('ok', 'Posted.');
    }

    public function invoices(Request $request, string $direction)
    {
        return view('finance.invoices', ['direction' => $direction, 'invoices' => Invoice::with('contact')->where('direction', $direction)->when($request->status, fn ($q, $s) => $q->where('status', $s))->latest('date')->latest('id')->paginate(30)->withQueryString()]);
    }

    public function invoiceForm(string $direction)
    {
        return view('finance.invoice-form', $this->lookups() + [
            'direction' => $direction, 'farm' => $this->current->farm, 'items' => Models\Item::orderBy('name')->get(), 'taxes' => Models\TaxRate::whereDate('effective_from', '<=', today())->latest('effective_from')->get()->unique('name'),
            'contacts' => Models\Contact::whereIn('kind', [$direction === 'sale' ? 'customer' : 'supplier', 'both'])->orderBy('name')->get(), 'rates' => Rates::all(),
        ]);
    }

    public function storeInvoice(Request $request, string $direction)
    {
        $request->merge(['lines' => array_values(array_filter((array) $request->input('lines'), fn ($l) => is_array($l) && filled($l['description'] ?? null)))]);
        $data = $request->validate([
            'contact_id' => ['required', CurrentFarm::owns(Models\Contact::class)], 'date' => 'required|date', 'due_on' => 'required|date|after_or_equal:date', 'number' => ['nullable', 'string', 'max:60', Rule::unique('invoices')->where('farm_id', $this->current->id())->where('direction', $direction)],
            'currency' => 'required|string|size:3|uppercase', 'exchange_rate' => 'required|numeric|gt:0', 'notes' => 'nullable|string|max:2000',
            'lines' => 'required|array|min:1|max:100', 'lines.*.description' => 'required|string|max:255', 'lines.*.quantity' => 'required|numeric|gt:0', 'lines.*.unit_price' => 'required|numeric|min:0', 'lines.*.tax_rate' => 'nullable|numeric|min:0|max:100',
            'lines.*.account_id' => ['required', CurrentFarm::owns(Account::class)], 'lines.*.item_id' => ['nullable', CurrentFarm::owns(Models\Item::class)], 'lines.*.cycle_id' => ['nullable', CurrentFarm::owns(Cycle::class)],
        ]);
        if ($data['currency'] === $this->current->farm->currency) {
            $data['exchange_rate'] = 1;
        } else {
            app(\App\Support\Access::class)->feature('multi-currency');
        }
        $invoice = DB::transaction(function () use ($data, $direction) {
            $data['number'] ??= ($direction === 'sale' ? 'INV-' : 'BILL-').str_pad((string) ((int) Invoice::max('id') + 1), 5, '0', STR_PAD_LEFT);
            $invoice = Invoice::create(collect($data)->except('lines')->all() + ['direction' => $direction]);
            $invoice->lines()->createMany(array_map(fn ($l) => ['tax_rate' => $l['tax_rate'] ?? 0] + $l, $data['lines']));
            $this->ledger->totals($invoice);

            return $invoice;
        });

        return redirect("/admin/finance/invoice/{$invoice->id}")->with('ok', 'Draft saved. Check it, then post it.');
    }

    public function invoice(int $id)
    {
        return view('finance.invoice', ['invoice' => Invoice::with(['contact', 'lines.account', 'lines.cycle', 'payments.account'])->findOrFail($id), 'cash' => Account::where('group', 'cash')->orderBy('code')->get(), 'farm' => $this->current->farm]);
    }

    public function invoiceAction(Request $request, int $id, string $action)
    {
        $invoice = Invoice::findOrFail($id);
        app(\App\Support\Access::class)->feature($invoice->direction.'s');
        if ($action === 'post') {
            $this->ledger->postInvoice($invoice, $request->boolean('override'));
        } elseif ($action === 'void') {
            $this->ledger->voidInvoice($invoice);
        } elseif ($action === 'delete') {
            abort_unless($invoice->status === 'draft', 422, 'Only a draft can be deleted.');
            $invoice->delete();

            return redirect("/admin/finance/invoices/{$invoice->direction}")->with('ok', 'Draft deleted.');
        } else {
            $data = $request->validate(['date' => 'required|date|before_or_equal:today', 'amount' => 'required|numeric|min:0.01', 'cash_id' => $this->cashRule(), 'exchange_rate' => 'nullable|numeric|gt:0', 'reference' => 'nullable|string|max:255']);
            $rate = $invoice->currency === $this->current->farm->currency ? 1 : (float) ($data['exchange_rate'] ?? $invoice->exchange_rate);
            $this->ledger->pay($invoice, $data['date'], (float) $data['amount'], (int) $data['cash_id'], $rate, $data['reference'] ?? null);
        }

        return back()->with('ok', ['post' => 'Posted to the ledger.', 'void' => 'Voided and reversed.', 'pay' => 'Payment recorded.'][$action]);
    }

    public function journal(Request $request)
    {
        return view('finance.journal', $this->lookups() + ['entries' => Models\JournalEntry::with(['lines.account', 'lines.cycle', 'user'])->latest('id')->paginate(25)]);
    }

    public function storeJournal(Request $request)
    {
        $request->merge(['lines' => array_values(array_filter((array) $request->input('lines'), fn ($l) => is_array($l) && filled($l['account_id'] ?? null)))]);
        $data = $request->validate(['date' => 'required|date', 'memo' => 'required|string|max:255', 'lines' => 'required|array|min:2', 'lines.*.account_id' => ['required', CurrentFarm::owns(Account::class)], 'lines.*.debit' => 'nullable|numeric|min:0', 'lines.*.credit' => 'nullable|numeric|min:0', 'lines.*.cycle_id' => ['nullable', CurrentFarm::owns(Cycle::class)]]);
        $this->ledger->post($data['date'], $data['memo'], array_map(fn ($l) => ['account' => (int) $l['account_id'], 'debit' => (float) ($l['debit'] ?? 0), 'credit' => (float) ($l['credit'] ?? 0), 'cycle_id' => $l['cycle_id'] ?? null], $data['lines']));

        return back()->with('ok', 'Journal posted.');
    }

    public function reverse(int $id)
    {
        $entry = Models\JournalEntry::with('lines')->findOrFail($id);
        if ($entry->source_type) {
            return back()->withErrors(['entry' => 'This entry came from a document. Void or correct the document instead.']);
        }
        $this->ledger->reverse($entry, today());

        return back()->with('ok', 'Reversed.');
    }

    public function report(Request $request, string $name)
    {
        $data = $request->validate(['from' => 'nullable|date', 'to' => 'nullable|date', 'account' => ['nullable', CurrentFarm::owns(Account::class)]]);
        $from = $data['from'] ?? now()->startOfYear()->toDateString();
        $to = $data['to'] ?? today()->toDateString();
        $accountId = (int) ($data['account'] ?? $this->ledger->account('1000')->id);
        $view = compact('name', 'from', 'to') + ['data' => match ($name) {
            'profit-and-loss' => $this->reports->profitAndLoss($from, $to), 'balance-sheet' => $this->reports->balanceSheet($to), 'cash-flow' => $this->reports->cashFlow($from, $to),
            'trial-balance' => $this->reports->balances(null, $to)->filter(fn ($a) => $a->balance != 0), 'enterprise-margins' => $this->reports->enterpriseMargins($from, $to),
            'receivables' => $this->reports->aged('sale'), 'payables' => $this->reports->aged('purchase'), 'vat' => $this->reports->vat($from, $to), 'general-ledger' => $this->reports->ledger($accountId, $from, $to),
            default => abort(404),
        }];

        return view('finance.report', $view + ['accounts' => Account::orderBy('code')->get(), 'accountId' => $accountId]);
    }

    public function reconcile(Request $request)
    {
        $cash = Account::where('group', 'cash')->orderBy('code')->get();
        $account = $cash->firstWhere('id', $request->integer('account')) ?? $cash->first();
        $lines = Models\JournalLine::with('entry')->where('account_id', $account->id);
        if ($request->isMethod('post')) {
            $data = $request->validate(['statement_date' => 'required|date', 'statement_balance' => 'required|numeric', 'lines' => 'array', 'lines.*' => 'integer']);
            $picked = (clone $lines)->whereNull('reconciled_on')->whereIn('id', $data['lines'] ?? [])->get();
            $already = (clone $lines)->whereNotNull('reconciled_on')->get()->sum(fn ($l) => $l->debit - $l->credit);
            $difference = round($data['statement_balance'] - $already - $picked->sum(fn ($l) => $l->debit - $l->credit), 2);
            if ($difference != 0) {
                return back()->withInput()->withErrors(['statement_balance' => 'The ticked lines differ from the statement by '.number_format($difference, 2).'. Nothing was saved.']);
            }
            Models\JournalLine::whereIn('id', $picked->modelKeys())->update(['reconciled_on' => $data['statement_date']]);

            return back()->with('ok', 'Reconciled.');
        }

        return view('finance.reconcile', compact('cash', 'account') + ['open' => $lines->whereNull('reconciled_on')->get()->sortBy('entry.date')]);
    }

    public function assets()
    {
        return view('finance.assets', ['assets' => Models\FixedAsset::orderBy('name')->get(), 'cash' => Account::whereIn('group', ['cash', 'loan', 'capital'])->orderBy('code')->get(), 'cycles' => Cycle::where('status', 'active')->get(), 'valuations' => Models\Valuation::with('cycle')->latest('id')->take(10)->get(), 'wages' => Models\WorkLog::where('posted', false)->sum('amount')]);
    }

    public function assetAction(Request $request, string $action)
    {
        if ($action === 'buy') {
            $data = $request->validate(['name' => 'required|string|max:120', 'acquired_on' => 'required|date|before_or_equal:today', 'cost' => 'required|numeric|min:0.01', 'salvage_value' => 'required|numeric|min:0|lte:cost', 'life_months' => 'required|integer|min:1|max:1200', 'paid_from' => ['required', CurrentFarm::owns(Account::class)]]);
            $this->ledger->acquireAsset(collect($data)->except('paid_from')->all(), (int) $data['paid_from']);

            return back()->with('ok', 'Asset added.');
        }
        if ($action === 'depreciate') {
            $total = $this->ledger->depreciate($request->validate(['to' => 'required|date|before_or_equal:today'])['to']);

            return back()->with('ok', $total > 0 ? 'Depreciation of '.number_format($total, 2).' posted.' : 'Depreciation is already up to date.');
        }
        if ($action === 'wages') {
            return back()->with('ok', 'Wages of '.number_format($this->ledger->accrueWages($request->validate(['to' => 'required|date|before_or_equal:today'])['to']), 2).' posted to Wages payable.');
        }
        $data = $request->validate(['cycle_id' => ['required', CurrentFarm::owns(Cycle::class)], 'date' => 'required|date|before_or_equal:today', 'fair_value' => 'required|numeric|min:0', 'basis' => 'nullable|string|max:255']);
        $this->ledger->revalue((int) $data['cycle_id'], $data['date'], (float) $data['fair_value'], $data['basis'] ?? null);

        return back()->with('ok', 'Valuation posted.');
    }

    // ---- Credit, repeating invoices, bank statements, forecast ---------------------
    public function credit(Request $request, int $id, \App\Services\Books $books)
    {
        $invoice = Invoice::findOrFail($id);
        $d = $request->validate(['line' => ['required', Rule::exists('invoice_lines', 'id')->where('invoice_id', $invoice->id)], 'quantity' => 'required|numeric|gt:0', 'date' => 'required|date|before_or_equal:today', 'reason' => 'required|string|max:120']);
        $books->credit($invoice, $invoice->lines()->findOrFail($d['line']), (float) $d['quantity'], $d['date'], $d['reason'], $request->boolean('restock'));

        return back()->with('ok', 'Credit saved. The amount owing is lower now.');
    }

    public function repeat(Request $request, int $id)
    {
        $invoice = Invoice::findOrFail($id);
        $d = $request->validate(['every' => 'required|in:week,month,quarter,year', 'next_on' => 'required|date|after:today', 'ends_on' => 'nullable|date|after:next_on']);
        Models\RecurringInvoice::create($d + ['invoice_id' => $invoice->id, 'post' => $request->boolean('post')]);

        return redirect('/admin/finance/recurring')->with('ok', 'It will be written for you each time.');
    }

    public function recurring()
    {
        return view('finance.recurring', ['rows' => Models\RecurringInvoice::with('invoice.contact')->orderByDesc('active')->orderBy('next_on')->get()]);
    }

    public function toggleRecurring(int $id)
    {
        $r = Models\RecurringInvoice::findOrFail($id);
        if (! $r->active) {
            app(\App\Support\Access::class)->need('recurring');
        }
        // Dates missed while it was off are not written afterwards.
        $next = $r->next_on;
        while (! $r->active && $next->lte(today())) {
            $next = Models\RecurringInvoice::step($next, $r->every);
        }
        $r->update(['active' => ! $r->active, 'next_on' => $next]);

        return back()->with('ok', $r->active ? 'Switched on.' : 'Stopped.');
    }

    public function bank(Request $request, \App\Services\Books $books)
    {
        $cash = Account::where('group', 'cash')->orderBy('code')->get();
        $account = $cash->firstWhere('id', $request->integer('account')) ?? $cash->firstWhere('code', '1010') ?? $cash->first();
        if ($request->isMethod('post')) {
            $request->validate(['file' => 'required|file|max:4096|extensions:csv,txt']);
            [$added, $skipped] = $books->import($account, $request->file('file')->get());

            return redirect("/admin/finance/bank?account={$account->id}")->with('ok', "{$added} new lines loaded".($skipped ? ", {$skipped} already here" : '').'. Clear matches were made for you.');
        }
        $open = Models\BankLine::where('account_id', $account->id)->whereNull('journal_line_id')->where('ignored', false)->orderByDesc('date')->paginate(25)->withQueryString();

        return view('finance.bank', $this->lookups() + ['cash' => $cash, 'account' => $account, 'open' => $open, 'ideas' => $books->suggest($open->getCollection(), $account), 'done' => Models\BankLine::with('match.entry')->where('account_id', $account->id)->whereNotNull('journal_line_id')->latest('date')->take(15)->get(), 'counts' => ['matched' => Models\BankLine::where('account_id', $account->id)->whereNotNull('journal_line_id')->count()]]);
    }

    public function bankLine(Request $request, int $id, \App\Services\Books $books)
    {
        $line = Models\BankLine::findOrFail($id);
        $d = $request->validate(['do' => 'required|in:post,link,ignore', 'account_id' => ['required_if:do,post', 'nullable', CurrentFarm::owns(Account::class)], 'entry' => 'required_if:do,link|nullable|integer', 'cycle_id' => ['nullable', CurrentFarm::owns(Cycle::class)]]);
        $books->resolve($line, $d['do'], $d);

        return back()->with('ok', ['post' => 'Posted and matched.', 'link' => 'Matched.', 'ignore' => 'Set aside.'][$d['do']]);
    }

    public function forecast(\App\Services\Books $books)
    {
        return view('finance.forecast', $books->forecast());
    }
}
