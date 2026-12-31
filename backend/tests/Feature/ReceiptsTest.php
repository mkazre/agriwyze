<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Bell;
use App\Models\Invoice;
use App\Models\Item;
use App\Models\JournalEntry;
use App\Models\Package;
use App\Models\Receipt;
use App\Models\User;
use App\Services\Claude;
use App\Services\Stock;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ReceiptsTest extends TestCase
{
    private function reader(array $change = []): object
    {
        $fake = new class($change + ['readable' => 'yes', 'take_again' => '', 'supplier' => 'Farm City', 'phone' => '0772', 'tax_number' => '', 'number' => 'A17', 'date' => today()->toDateString(), 'currency' => 'USD', 'paid' => true, 'pay_way' => 'cash', 'lines' => [
            ['what' => 'Broiler starter 50 kg', 'quantity' => 2, 'unit' => 'bag', 'price' => 30, 'total' => 60, 'account' => '5000', 'item' => '999', 'cycle' => ''], ['what' => 'Transport', 'quantity' => 1, 'unit' => '', 'price' => 10, 'total' => 10, 'account' => '5090', 'item' => '', 'cycle' => 'x'],
        ], 'tax_total' => 0, 'tax_inside' => true, 'total' => 70, 'doubts' => []]) extends Claude
        {
            public array $seen = [];

            public function __construct(public array $answer) {}

            public function json(string $feature, string $system, array $content, array $schema): array
            {
                $this->seen = $content;

                return $this->answer;
            }
        };
        $this->app->instance(Claude::class, $fake);

        return $fake;
    }

    private function send(User $u, int $n = 0): Receipt
    {
        $this->actingAs($u)->post('/admin/receipts', ['papers' => [UploadedFile::fake()->image('r.jpg', 400 + $n, 600)], 'note' => 'House 2'])->assertRedirect()->assertSessionHasNoErrors();

        return Receipt::withoutGlobalScopes()->latest('id')->first();
    }

    private function form(Receipt $r, array $change = []): array
    {
        return $change + ['supplier' => $r->supplier, 'number' => $r->number, 'date' => $r->date->toDateString(), 'currency' => 'USD', 'paid' => '1', 'cash_id' => Account::where('code', '1000')->value('id'), 'lines' => $r->data['lines']];
    }

    public function test_a_photo_becomes_a_paid_bill_with_stock_and_a_second_copy_is_noticed(): void
    {
        Storage::fake();
        [$user, $farm] = $this->farm();
        $this->use($farm);
        $feed = Item::create(['name' => 'Starter', 'category' => 'feed', 'unit' => 'bag']);
        $ai = $this->reader();
        $r = $this->send($user);
        $this->assertSame('read', $r->status);
        $this->assertStringContainsString('House 2', end($ai->seen)['text']);
        $this->assertNull($r->data['lines'][0]['item_id'], 'An id the farm does not have is dropped.');
        $this->assertSame(1, Bell::where('path', "/admin/receipts/{$r->id}")->count());
        $this->get("/admin/receipts/{$r->id}")->assertOk()->assertSee('Broiler starter 50 kg');
        $this->get("/admin/receipts/{$r->id}/photo/0")->assertOk();
        $lines = $r->data['lines'];
        $lines[0]['item_id'] = $feed->id;
        $lines[] = ['what' => 'Discount', 'quantity' => 1, 'price' => -7, 'account_id' => $lines[1]['account_id']];
        $this->post("/admin/receipts/{$r->id}", $this->form($r, ['lines' => $lines]))->assertRedirect('/admin/receipts')->assertSessionHasNoErrors();
        $bill = Invoice::first();
        $this->assertSame(['paid', 'A17', 63.0], [$bill->status, $bill->number, (float) $bill->total]);
        $this->assertSame(2.0, $feed->fresh()->on_hand);
        $this->assertSame(27.0, $feed->fresh()->average_cost);
        $this->post("/admin/receipts/{$r->id}", $this->form($r))->assertNotFound();

        // The same file again leads to the first one. Another photo of the same paper is noticed.
        $this->assertSame($r->id, $this->send($user)->id);
        $two = $this->send($user, 1);
        $this->post("/admin/receipts/{$two->id}", $this->form($two))->assertSessionHasErrors('receipt');
        $this->post("/admin/receipts/{$two->id}", $this->form($two, ['same_ok' => 1]))->assertSessionHasNoErrors();
        $this->assertSame(2, Invoice::count());
    }

    public function test_without_bills_in_the_package_it_is_money_out_and_tax_can_be_split_off(): void
    {
        Storage::fake();
        [$user, $farm] = $this->farm();
        $this->use($farm);
        $this->reader();
        $r = $this->send($user);
        $this->post("/admin/receipts/{$r->id}", $this->form($r, ['tax' => 9.13]))->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(70, (float) Invoice::first()->total, .02);
        $this->assertEqualsWithDelta(9.13, (float) Invoice::first()->tax, .02);

        $p = Package::where('slug', 'enterprise')->first();
        $few = Package::where('slug', 'home')->first();
        $few->update(['features' => array_values(array_diff($few->features, ['purchases']))]);
        [$small, $yard] = $this->farm('small@example.test', 'home');
        $this->use($yard);
        $r = $this->send($small);
        $this->post("/admin/receipts/{$r->id}", $this->form($r))->assertSessionHasNoErrors();
        $this->assertSame(0, Invoice::count());
        $this->assertSame(70.0, (float) JournalEntry::find($r->fresh()->journal_entry_id)->lines()->sum('credit'));
    }

    public function test_workers_send_but_do_not_book_and_farms_and_limits_hold(): void
    {
        Storage::fake();
        [$user, $farm] = $this->farm();
        [$other] = $this->farm('other@example.test');
        $worker = User::create(['name' => 'W', 'email' => 'w@example.test', 'password' => 'password123']);
        $worker->forceFill(['email_verified_at' => now()])->save();
        $farm->users()->attach($worker, ['role' => 'worker']);
        $this->reader();
        $mine = $this->send($user);
        $r = $this->send($worker, 3);
        $this->use($farm, 'worker');
        $this->get("/admin/receipts/{$r->id}")->assertOk()->assertDontSee('Save in my books');
        $this->get("/admin/receipts/{$mine->id}")->assertNotFound();
        $this->post("/admin/receipts/{$r->id}", $this->form($r))->assertForbidden();
        $this->actingAs($other)->get("/admin/receipts/{$r->id}")->assertNotFound();
        $this->get("/admin/receipts/{$r->id}/photo/0")->assertNotFound();

        $p = Package::where('slug', 'home')->first();
        $p->update(['limits' => ['receipts' => 1] + $p->limits]);
        [$small] = $this->farm('small@example.test', 'home');
        $this->send($small, 5);
        $this->post('/admin/receipts', ['papers' => [UploadedFile::fake()->image('r.jpg', 420, 600)]]);
        $this->assertSame(1, Receipt::withoutGlobalScopes()->where('user_id', $small->id)->count());
    }

    public function test_a_bad_photo_can_be_filled_in_by_hand_and_wrong_sums_are_pointed_out(): void
    {
        Storage::fake();
        [$user, $farm] = $this->farm();
        $this->use($farm);
        $this->reader(['readable' => 'no', 'take_again' => 'It is too dark.', 'lines' => [], 'total' => 0, 'supplier' => '', 'number' => '', 'date' => '']);
        $r = $this->send($user);
        $this->assertSame('failed', $r->status);
        $this->get("/admin/receipts/{$r->id}")->assertOk()->assertSee('It is too dark.')->assertSee('Save in my books');
        $this->reader(['total' => 80, 'date' => '2009-01-01']);
        $this->post("/admin/receipts/{$r->id}/again")->assertRedirect();
        $this->assertCount(2, $r->fresh()->data['doubts']);
        $this->post("/admin/receipts/{$r->id}/drop")->assertRedirect('/admin/receipts');
        $this->assertSame([], $r->fresh()->papers);
        $this->assertSame(0, \Illuminate\Support\Facades\DB::table('stored_files')->where('path', 'like', 'receipts/%')->count());
    }
}
