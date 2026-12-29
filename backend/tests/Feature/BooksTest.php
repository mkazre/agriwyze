<?php

namespace Tests\Feature;

use App\Models;
use App\Models\Account;
use App\Models\BankLine;
use App\Models\Invoice;
use App\Models\JournalLine;
use App\Services\Books;
use App\Services\Ledger;
use Tests\TestCase;

class BooksTest extends TestCase
{
    private function id(string $code): int
    {
        return Account::where('code', $code)->value('id');
    }

    private function invoice(float $qty = 10, float $price = 5): Invoice
    {
        $c = Models\Contact::firstOrCreate(['name' => 'Butchery'], ['kind' => 'customer', 'terms_days' => 7]);
        $i = Invoice::create(['direction' => 'sale', 'number' => 'INV-'.(Invoice::count() + 1), 'contact_id' => $c->id, 'date' => today(), 'due_on' => today()->addDays(7)]);
        $i->lines()->create(['description' => 'Birds', 'quantity' => $qty, 'unit_price' => $price, 'account_id' => Account::where('type', 'income')->value('id')]);
        app(Ledger::class)->postInvoice($i);

        return $i->fresh();
    }

    public function test_credit_note_lowers_the_debt_and_cannot_pass_the_invoice(): void
    {
        [$user, $farm] = $this->farm();
        $i = $this->invoice();
        $go = fn ($q) => $this->actingAs($user)->post("/admin/finance/invoice/{$i->id}/credit", ['line' => $i->lines->first()->id, 'quantity' => $q, 'date' => today()->toDateString(), 'reason' => 'Two were dead']);
        $go(2)->assertSessionHasNoErrors();
        $this->use($farm);
        $this->assertSame(40.0, round($i->fresh()->total - $i->fresh()->paid, 2));
        $go(9)->assertSessionHasErrors('credit');
        $this->get("/admin/finance/invoice/{$i->id}")->assertOk()->assertSee('Credit note');
        $this->use($farm);
        $this->assertEqualsWithDelta(0, JournalLine::sum('debit') - JournalLine::sum('credit'), .001);
    }

    public function test_repeating_invoice_is_written_once_per_date(): void
    {
        [$user, $farm] = $this->farm();
        $i = $this->invoice();
        $this->actingAs($user)->post("/admin/finance/invoice/{$i->id}/repeat", ['every' => 'week', 'next_on' => today()->addWeek()->toDateString(), 'post' => 1])->assertSessionHasNoErrors();
        $farm->subscription->update(['free' => true]);
        $this->travel(15)->days();
        app(Books::class)->repeatAll();
        app(Books::class)->repeatAll();
        $this->use($farm);
        $this->assertSame(3, Invoice::count());
        $this->assertSame(3, Invoice::where('status', 'posted')->count());
        $this->get('/admin/finance/recurring')->assertOk()->assertSee('Butchery');
    }

    public function test_bank_statement_matches_and_never_loads_twice(): void
    {
        [$user, $farm] = $this->farm();
        app(Ledger::class)->cash('out', today()->subDays(3)->toDateString(), Account::where('type', 'expense')->value('id'), $this->id('1010'), 25, 'Vaccine');
        $csv = "Date,Description,Debit,Credit\n".today()->subDays(2)->format('d/m/Y').",VET SHOP HARARE,25.00,\n".today()->subDay()->format('d/m/Y').",BANK CHARGES,3.50,\n".today()->format('d/m/Y').",DEPOSIT BUTCHERY,,\"1,200.00\"\n";
        $send = fn () => $this->actingAs($user)->post("/admin/finance/bank?account={$this->id('1010')}", ['file' => \Illuminate\Http\UploadedFile::fake()->createWithContent('s.csv', $csv)]);
        $send()->assertSessionHasNoErrors();
        $this->use($farm);
        $this->assertSame([-25.0, -3.5, 1200.0], BankLine::orderBy('date')->pluck('amount')->map(fn ($a) => (float) $a)->all());
        $this->assertSame(1, BankLine::whereNotNull('journal_line_id')->count());
        $send();
        $this->use($farm);
        $this->assertSame(3, BankLine::count());
        $this->get('/admin/finance/bank')->assertOk()->assertSee('BANK CHARGES');
        $this->use($farm);
        $line = BankLine::where('amount', -3.5)->first();
        $this->post("/admin/finance/bank/{$line->id}", ['do' => 'post', 'account_id' => Account::where('type', 'expense')->value('id')])->assertSessionHasNoErrors();
        $this->use($farm);
        $this->assertNotNull($line->fresh()->journal_line_id);
    }

    public function test_forecast_finds_the_day_cash_runs_out(): void
    {
        [$user, $farm] = $this->farm();
        app(Ledger::class)->cash('in', today()->toDateString(), $this->id('3000'), $this->id('1010'), 100, 'Start');
        $s = Models\Contact::create(['name' => 'Miller', 'kind' => 'supplier', 'terms_days' => 20]);
        $b = Invoice::create(['direction' => 'purchase', 'number' => 'B1', 'contact_id' => $s->id, 'date' => today(), 'due_on' => today()->addDays(20)]);
        $b->lines()->create(['description' => 'Feed', 'quantity' => 1, 'unit_price' => 150, 'account_id' => Account::where('type', 'expense')->value('id')]);
        app(Ledger::class)->postInvoice($b);
        $f = app(Books::class)->forecast();
        $this->assertSame([today()->addDays(20)->toDateString(), -50.0], [$f['cliff'], $f['end']]);
        $this->actingAs($user)->get('/admin/finance/forecast')->assertOk()->assertSee('Cash runs out on');
    }

    public function test_feed_in_a_daily_record_leaves_the_store_room(): void
    {
        [$user, $farm] = $this->farm();
        $this->actingAs($user)->post('/admin/cycles', ['enterprise' => 'broilers', 'name' => 'B', 'quantity' => 100, 'started_on' => today()->toDateString()]);
        $this->use($farm);
        $feed = Models\Item::create(['name' => 'Starter', 'category' => 'feed', 'unit' => 'kg']);
        app(\App\Services\Stock::class)->move($feed, 'opening', 50, today()->toDateString(), .5);
        $c = Models\Cycle::first();
        $c->update(['feed_item_id' => $feed->id]);
        $rec = fn ($kg) => $this->post("/admin/cycles/{$c->id}/record", ['date' => today()->toDateString(), 'feed_kg' => $kg])->assertSessionHasNoErrors();
        $rec(20);
        $rec(15);
        $this->use($farm);
        $this->assertSame(35.0, (float) $feed->fresh()->on_hand, 'Correcting the day moves only the difference.');
        $rec(60);
        $this->use($farm);
        $this->assertSame(0.0, (float) $feed->fresh()->on_hand);
        $this->assertSame(1, Models\Alert::where('title', 'Check stock of Starter')->count());
    }
}
