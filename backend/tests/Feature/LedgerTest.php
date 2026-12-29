<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Contact;
use App\Models\Cycle;
use App\Models\FixedAsset;
use App\Models\Invoice;
use App\Models\Item;
use App\Models\JournalEntry;
use App\Models\Recipe;
use App\Models\Treatment;
use App\Models\Worker;
use App\Models\WorkLog;
use App\Services\Ledger;
use App\Services\Reports;
use App\Services\Stock;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class LedgerTest extends TestCase
{
    private Ledger $ledger;

    private Reports $reports;

    protected function setUp(): void
    {
        parent::setUp();
        $this->farm();
        $this->ledger = app(Ledger::class);
        $this->reports = app(Reports::class);
    }

    private function id(string $code): int
    {
        return Account::where('code', $code)->value('id');
    }

    private function balance(string $code): float
    {
        return (float) $this->reports->balances(null, null)->firstWhere('code', $code)->balance;
    }

    private function invoice(string $direction, array $lines, array $more = []): Invoice
    {
        $contact = Contact::create(['name' => 'Partner', 'kind' => 'both']);
        $invoice = Invoice::create($more + ['direction' => $direction, 'number' => uniqid(), 'contact_id' => $contact->id, 'date' => '2026-03-01', 'due_on' => '2026-03-31']);
        $invoice->lines()->createMany($lines);

        return $invoice;
    }

    private function assertBooksBalance(): void
    {
        $b = $this->reports->balances(null, null);
        $this->assertEqualsWithDelta(0, $b->sum('balance'), 0.001);
        $sheet = $this->reports->balanceSheet('2030-01-01');
        $this->assertEqualsWithDelta($sheet['total_assets'], $sheet['total_claims'], 0.001);
    }

    private function assertRefused(callable $do): void
    {
        $before = JournalEntry::count();
        try {
            $do();
        } catch (ValidationException) {
            $this->assertSame($before, JournalEntry::count(), 'A refused action must not post anything.');

            return;
        }
        $this->fail('Expected the action to be refused.');
    }

    public function test_unbalanced_and_locked_entries_are_refused(): void
    {
        $this->assertRefused(fn () => $this->ledger->post('2026-03-01', 'Bad', [['account' => '1000', 'debit' => 10], ['account' => '4000', 'credit' => 9.99]]));
        app(\App\Support\CurrentFarm::class)->farm->update(['books_locked_until' => '2026-02-28']);
        $this->assertRefused(fn () => $this->ledger->cash('in', '2026-02-28', $this->id('4000'), $this->id('1000'), 5, 'Late'));
        $this->ledger->cash('in', '2026-03-01', $this->id('4000'), $this->id('1000'), 5, 'Open month');
        $this->assertSame(5.0, $this->balance('1000'));
    }

    public function test_foreign_currency_sale_with_vat_clears_exactly_and_books_the_exchange_loss(): void
    {
        $inv = $this->invoice('sale', [['description' => 'Maize', 'quantity' => 3, 'unit_price' => 333.33, 'tax_rate' => 15.5, 'account_id' => $this->id('4000')]], ['currency' => 'ZWG', 'exchange_rate' => 0.037]);
        $this->ledger->postInvoice($inv);
        $this->assertSame(1154.99, $inv->fresh()->total);
        $this->assertGreaterThan(0, $this->balance('1100'));
        $this->ledger->pay($inv, '2026-03-10', 400, $this->id('1010'), 0.036);
        $this->ledger->pay($inv, '2026-03-20', 754.99, $this->id('1010'), 0.035);
        $this->assertSame('paid', $inv->fresh()->status);
        $this->assertSame(0.0, $this->balance('1100'), 'No rounding cents may be left on receivables.');
        $this->assertGreaterThan(0, $this->balance('4300'), 'A falling rate is a loss (debit).');
        $this->assertBooksBalance();
        $this->assertRefused(fn () => $this->ledger->pay($inv, '2026-03-21', 1, $this->id('1010')));
    }

    public function test_stock_purchase_use_and_void(): void
    {
        $feed = Item::create(['name' => 'Feed', 'category' => 'feed', 'unit' => 'kg']);
        $cycle = Cycle::create(['enterprise' => 'broilers', 'name' => 'Batch 1', 'started_on' => '2026-03-01', 'quantity' => 100]);
        $line = fn ($q, $p) => [['description' => 'Feed', 'quantity' => $q, 'unit_price' => $p, 'account_id' => $this->id('5000'), 'item_id' => $feed->id]];
        $this->ledger->postInvoice($this->invoice('purchase', $line(100, 0.5)));
        $second = $this->invoice('purchase', $line(100, 0.7));
        $this->ledger->postInvoice($second);
        $this->assertEqualsWithDelta(0.6, $feed->fresh()->average_cost, 0.00001);

        app(Stock::class)->move($feed, 'use', -50, '2026-03-05', cycleId: $cycle->id);
        $this->assertSame(90.0, $this->balance('1200'));
        $this->assertSame(30.0, $this->reports->profitAndLoss(null, null, $cycle->id)['total_cost']);
        $this->assertRefused(fn () => app(Stock::class)->move($feed, 'use', -151, '2026-03-05'));

        $this->ledger->voidInvoice($second);
        $this->assertSame(50.0, $feed->fresh()->on_hand);
        $this->assertEqualsWithDelta($feed->fresh()->on_hand * $feed->fresh()->average_cost, $this->balance('1200'), 0.01);
        $this->assertBooksBalance();
    }

    public function test_recipe_carries_true_cost_into_the_product(): void
    {
        $maize = Item::create(['name' => 'Maize', 'unit' => 'kg']);
        $mix = Item::create(['name' => 'Mix', 'unit' => 'kg']);
        app(Stock::class)->move($maize, 'opening', 200, '2026-03-01', 0.3);
        $recipe = Recipe::create(['name' => 'Mix', 'kind' => 'feed', 'output_item_id' => $mix->id, 'yield_quantity' => 98]);
        $recipe->ingredients()->create(['item_id' => $maize->id, 'quantity' => 100]);
        app(Stock::class)->produce($recipe, 1, '2026-03-02');
        $this->assertSame(98.0, $mix->fresh()->on_hand);
        $this->assertEqualsWithDelta(30 / 98, $mix->fresh()->average_cost, 0.0001);
        $this->assertSame(60.0, $this->balance('1200'));
    }

    public function test_sale_inside_a_withdrawal_period_is_blocked(): void
    {
        $cycle = Cycle::create(['enterprise' => 'broilers', 'name' => 'Batch', 'started_on' => '2026-02-01', 'quantity' => 100]);
        Treatment::create(['cycle_id' => $cycle->id, 'date' => '2026-02-25', 'product' => 'Antibiotic', 'withdrawal_days' => 7]);
        $line = [['description' => 'Birds', 'quantity' => 10, 'unit_price' => 6, 'account_id' => $this->id('4010'), 'cycle_id' => $cycle->id]];
        $early = $this->invoice('sale', $line, ['date' => '2026-03-03']);
        $this->assertRefused(fn () => $this->ledger->postInvoice($early));
        $this->assertSame('draft', $early->fresh()->status);
        $this->ledger->postInvoice($this->invoice('sale', $line, ['date' => '2026-03-04', 'due_on' => '2026-04-04']));
        $this->assertSame(-60.0, $this->balance('4010'));
    }

    public function test_depreciation_is_repeatable_and_stops_at_salvage_value(): void
    {
        $asset = $this->ledger->acquireAsset(['name' => 'Pump', 'acquired_on' => '2026-01-15', 'cost' => 1300, 'salvage_value' => 100, 'life_months' => 12], $this->id('1010'));
        $this->assertSame(300.0, $this->ledger->depreciate('2026-03-31'));
        $this->assertSame(0.0, $this->ledger->depreciate('2026-03-31'));
        $this->assertSame(100.0, $this->ledger->depreciate('2026-04-10'));
        $this->assertSame(800.0, $this->ledger->depreciate('2029-01-31'));
        $this->assertSame(1200.0, FixedAsset::find($asset->id)->accumulated_depreciation);
        $this->assertBooksBalance();
    }

    public function test_wages_post_once_to_the_cycle_worked_on(): void
    {
        $cycle = Cycle::create(['enterprise' => 'maize', 'name' => 'Block A', 'started_on' => '2026-03-01', 'hectares' => 1]);
        $worker = Worker::create(['name' => 'Tendai', 'rate' => 6]);
        WorkLog::create(['worker_id' => $worker->id, 'cycle_id' => $cycle->id, 'date' => '2026-03-02', 'units' => 2, 'amount' => 12]);
        WorkLog::create(['worker_id' => $worker->id, 'date' => '2026-03-03', 'units' => 1, 'amount' => 6]);
        $this->assertSame(18.0, $this->ledger->accrueWages('2026-03-31'));
        $this->assertSame(-18.0, $this->balance('2200'));
        $this->assertSame(12.0, $this->reports->profitAndLoss(null, null, $cycle->id)['total_cost']);
        $this->assertRefused(fn () => $this->ledger->accrueWages('2026-03-31'));
    }

    public function test_revaluation_moves_only_the_difference_and_cash_flow_ties_to_cash(): void
    {
        $cycle = Cycle::create(['enterprise' => 'beef', 'name' => 'Herd', 'started_on' => '2026-01-01', 'quantity' => 10]);
        $this->ledger->revalue($cycle->id, '2026-03-01', 5000, null);
        $this->ledger->revalue($cycle->id, '2026-04-01', 4600, null);
        $this->assertSame(4600.0, $this->balance('1400'));
        $this->ledger->cash('in', '2026-03-02', $this->id('3000'), $this->id('1010'), 1000, 'Capital');
        $this->ledger->cash('out', '2026-03-03', $this->id('5000'), $this->id('1010'), 250, 'Feed');
        $flow = $this->reports->cashFlow('2026-03-01', '2026-03-31');
        $this->assertSame(750.0, $flow['closing']);
        $this->assertSame($flow['closing'] - $flow['opening'], (float) collect($flow['sections'])->flatten()->sum());
        $this->assertBooksBalance();
    }
}
