<?php

namespace Tests\Feature;

use App\Http\Controllers\BillingController;
use App\Models\Account;
use App\Models\Charge;
use App\Models\JournalLine;
use App\Models\Package;
use App\Services\Billing;
use App\Services\Paynow;
use App\Support\Hq;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BillingTest extends TestCase
{
    private function ours(string $code): float
    {
        return Hq::books(fn () => round((float) JournalLine::where('account_id', Account::where('code', $code)->value('id'))->selectRaw('COALESCE(SUM(credit - debit), 0) AS b')->value('b'), 2));
    }

    public function test_paynow_hash_matches_their_published_example(): void
    {
        config(['services.paynow.key' => '3e9fed89-60e1-4ce5-ab6e-6b1eb2d4f977', 'services.paynow.id' => '1201']);
        $values = ['id' => '1201', 'reference' => 'TEST REF', 'amount' => '99.99', 'additionalinfo' => 'A test ticket transaction', 'returnurl' => 'http://www.google.com/search?q=returnurl', 'resulturl' => 'http://www.google.com/search?q=resulturl', 'status' => 'Message'];
        $this->assertSame('2A033FC38798D913D42ECB786B9B19645ADEDBDE788862032F1BD82CF3B92DEF84F316385D5B40DBB35F1A4FD7D5BFE73835174136463CDD48C9366B0749C689', app(Paynow::class)->hash($values, config('services.paynow.key')));
    }

    public function test_paying_starts_the_package_and_income_is_earned_month_by_month(): void
    {
        $this->travelTo('2027-01-01 08:00');
        [$user, $farm] = $this->farm('a@example.test', 'home');
        $p = Package::where('slug', 'commercial')->first();
        $this->actingAs($user)->post('/admin/billing', ['package' => $p->id, 'interval' => 'year'])->assertRedirect();
        $c = Charge::firstOrFail();
        $this->assertSame($p->price_year, $c->amount);
        $this->get(BillingController::link($c))->assertOk()->assertSee($c->reference);
        $this->get('/pay/'.$c->reference)->assertForbidden();
        app(Billing::class)->settle($c, 'manual', 'X1');
        app(Billing::class)->settle($c->fresh(), 'manual', 'X1'); // twice changes nothing
        $s = $farm->subscription->fresh();
        $this->assertSame([$p->id, 'active', '2028-01-01'], [$s->package_id, $s->state(), $s->period_end->toDateString()]);
        $this->assertSame($p->price_year, $this->ours('2300'), 'Money paid ahead is owed to the customer first.');
        $this->assertSame(0.0, $this->ours('4500'));
        $this->travelTo('2027-07-02 08:00');
        app(Billing::class)->recognise(today());
        $earned = $this->ours('4500');
        $this->assertEqualsWithDelta($p->price_year / 2, $earned, $p->price_year * .02);
        $this->assertEqualsWithDelta($p->price_year, $earned + $this->ours('2300'), .001);
        app(Billing::class)->recognise(today());
        $this->assertSame($earned, $this->ours('4500'));
        $this->travelTo('2028-02-01 08:00');
        app(Billing::class)->recognise(today());
        $this->assertSame($p->price_year, $this->ours('4500'));
        $this->assertSame(0.0, $this->ours('2300'));
    }

    public function test_upgrade_gives_credit_and_downgrade_waits(): void
    {
        $this->travelTo('2027-03-01 08:00');
        [$user, $farm] = $this->farm('a@example.test', 'grower');
        $b = app(Billing::class);
        $grower = Package::where('slug', 'grower')->first();
        $big = Package::where('slug', 'commercial')->first();
        $b->settle($b->choose($farm->subscription, $grower, 'month'), 'manual');
        $this->travelTo('2027-03-16 20:00');
        $q = $b->quote($farm->subscription->fresh(), $big, 'month');
        $this->assertFalse($q['later']);
        $this->assertEqualsWithDelta($big->price_month - $grower->price_month / 2, $q['net'], .02);
        $b->settle($b->choose($farm->subscription->fresh(), $big, 'month'), 'manual');
        $this->assertSame($big->id, $farm->subscription->fresh()->package_id);
        $this->assertNull($b->choose($farm->subscription->fresh(), $grower, 'month'));
        $this->assertSame($big->id, $farm->subscription->fresh()->package_id);
        $this->assertSame($grower->id, $farm->subscription->fresh()->next_package_id);
    }

    public function test_a_forged_payment_message_changes_nothing(): void
    {
        config(['services.paynow.key' => 'secret-key', 'services.paynow.id' => '1']);
        [, $farm] = $this->farm();
        $c = app(Billing::class)->charge('subscription', 12, 'Grower', ['farm_id' => $farm->id, 'package_id' => Package::where('slug', 'grower')->value('id'), 'interval' => 'month']);
        $c->update(['gateway' => 'paynow', 'poll_url' => 'https://www.paynow.co.zw/Interface/CheckPayment/?guid=1']);
        $reply = ['reference' => $c->reference, 'paynowreference' => '9', 'amount' => '12.00', 'status' => 'Paid', 'pollurl' => $c->poll_url];
        Http::fake(['*' => Http::sequence()
            ->push(http_build_query($reply + ['hash' => 'FORGED']))
            ->push(http_build_query(['amount' => '1.00'] + $reply + ['hash' => app(Paynow::class)->hash(array_replace($reply, ['amount' => '1.00']), 'secret-key')]))
            ->push(http_build_query($reply + ['hash' => app(Paynow::class)->hash($reply, 'secret-key')]))]);
        foreach ([1, 2] as $_) {
            $this->withoutExceptionHandling();
            try {
                $this->post('/pay/paynow', ['reference' => $c->reference, 'status' => 'Paid']);
            } catch (\Throwable) {
            }
            $this->assertNotSame('paid', $c->fresh()->status);
        }
        $this->post('/pay/paynow', ['reference' => $c->reference, 'status' => 'Paid'])->assertOk();
        $this->assertSame('paid', $c->fresh()->status);
    }

    public function test_bank_payments_wait_for_us_and_the_test_button_is_local_only(): void
    {
        [$user, $farm] = $this->farm();
        $c = app(Billing::class)->charge('subscription', 12, 'Grower', ['farm_id' => $farm->id, 'package_id' => Package::where('slug', 'grower')->value('id'), 'interval' => 'month']);
        $link = BillingController::link($c);
        $this->post($link, ['way' => 'test'])->assertNotFound();
        $this->post($link, ['way' => 'manual', 'payer_reference' => 'MP123'])->assertRedirect();
        $this->assertSame('review', $c->fresh()->status);
        $this->actingAs($user)->post("/platform/payments/{$c->id}/approve")->assertNotFound();
        $user->forceFill(['is_super' => true])->save();
        $this->post("/platform/payments/{$c->id}/approve")->assertRedirect();
        $this->assertSame('paid', $c->fresh()->status);
    }

    public function test_daily_job_runs(): void
    {
        $this->farm();
        $this->artisan('agriwyze:daily')->expectsOutput('Done: subscriptions')->expectsOutput('Done: repeating invoices')->expectsOutput('Done: unpaid orders')->assertSuccessful();
    }
}
