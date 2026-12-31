<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Animal;
use App\Models\Bell;
use App\Models\Contact;
use App\Models\Cycle;
use App\Models\Diagnosis;
use App\Models\Farm;
use App\Models\Invoice;
use App\Models\Item;
use App\Models\Listing;
use App\Models\MarketOrder;
use App\Models\Package;
use App\Models\Treatment;
use App\Models\User;
use App\Support\Hq;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MarketTest extends TestCase
{
    private function seller(string $email = 'seller@example.test', string $package = 'enterprise'): array
    {
        [$u, $f] = $this->farm($email, $package);
        $f->update(['region' => 'Marondera', 'market' => ['phone' => '077 111 2222', 'pay' => 'EcoCash 077 111 2222 T Moyo']]);

        return [$u, $f->fresh()];
    }

    private function buyer(string $email = 'buyer@example.test'): User
    {
        $u = User::create(['name' => 'Bea Buyer', 'email' => $email, 'password' => 'password123']);
        $u->forceFill(['email_verified_at' => now()])->save();

        return $u;
    }

    private function sell(User $u, array $d = []): Listing
    {
        $this->actingAs($u)->post('/admin/market', $d + ['category' => 'chickens', 'title' => 'Broilers live', 'unit' => 'bird', 'price' => 7, 'quantity' => 100, 'minimum' => 5, 'offers' => 1, 'pickup' => 1, 'go' => 'live'])->assertSessionHasNoErrors();

        return Listing::withoutGlobalScope('farm')->latest('id')->first();
    }

    private function ask(User $b, Listing $l, array $d = [])
    {
        return $this->actingAs($b)->post("/market/{$l->id}/order", $d + ['quantity' => 20, 'way' => 'pickup', 'name' => 'Bea', 'phone' => '071 333 4444']);
    }

    public function test_an_offer_goes_back_and_forth_until_it_is_paid_handed_over_and_in_the_books(): void
    {
        [$u, $f] = $this->seller();
        $b = $this->buyer();
        $l = $this->sell($u);
        $this->ask($b, $l, ['price' => 6])->assertSessionHasNoErrors();
        $o = MarketOrder::withoutGlobalScope('farm')->first();
        $this->assertSame('asked', $o->status);
        // Nobody sees the other's phone number yet.
        $this->get("/buyer/orders/{$o->id}")->assertOk()->assertDontSee('077 111 2222');
        $this->get($l->path())->assertOk()->assertDontSee('077 111 2222');
        $this->actingAs($u)->get("/admin/market/orders/{$o->id}")->assertOk()->assertDontSee('071 333 4444');
        $this->post("/admin/market/orders/{$o->id}/offer", ['price' => 6.5])->assertSessionHasNoErrors();
        $this->post("/admin/market/orders/{$o->id}/accept")->assertSessionHasErrors('order'); // not the farm's turn
        $this->actingAs($b)->post("/buyer/orders/{$o->id}/accept")->assertSessionHasNoErrors();
        $this->assertSame(80.0, $l->fresh()->quantity ?? Listing::withoutGlobalScope('farm')->find($l->id)->quantity);
        $this->get("/buyer/orders/{$o->id}")->assertSee('077 111 2222')->assertSee('$130.00');
        $this->post("/buyer/orders/{$o->id}/paying", ['paid_ref' => 'MP12345'])->assertSessionHasNoErrors();
        $this->actingAs($u)->get("/admin/market/orders/{$o->id}")->assertSee('071 333 4444')->assertSee('MP12345');
        $this->post("/admin/market/orders/{$o->id}/paid", ['amount' => 200])->assertSessionHasErrors('amount');
        $this->post("/admin/market/orders/{$o->id}/paid", ['amount' => 130])->assertSessionHasNoErrors();
        $this->post("/admin/market/orders/{$o->id}/handed")->assertSessionHasNoErrors();
        $this->use($f);
        $cash = Account::where('code', '1020')->first();
        $this->post("/admin/market/orders/{$o->id}/book", ['cash_id' => $cash->id])->assertSessionHasNoErrors();
        $this->post("/admin/market/orders/{$o->id}/book", ['cash_id' => $cash->id])->assertSessionHasErrors('order');
        $this->use($f);
        $i = Invoice::sole();
        $this->assertSame(['paid', 130.0, 130.0], [$i->status, $i->total, $i->paid]);
        $this->assertSame('Bea', Contact::sole()->name);
        $this->actingAs($b)->post("/buyer/orders/{$o->id}/received")->assertSessionHasNoErrors();
        $this->post("/buyer/orders/{$o->id}/review", ['stars' => 5, 'body' => 'Fat birds'])->assertSessionHasNoErrors();
        $this->get('/market/farm/'.$f->id)->assertOk()->assertSee('Fat birds')->assertSee('5 of 5');
        $this->assertTrue(Bell::where('user_id', $b->id)->where('topic', 'market')->exists());
        $this->assertTrue(Bell::where('user_id', $u->id)->where('title', 'like', 'Offer for%')->exists());
    }

    public function test_the_last_birds_cannot_be_sold_twice_and_come_back_when_cancelled(): void
    {
        [$u] = $this->seller();
        $l = $this->sell($u, ['quantity' => 30]);
        foreach (['a', 'b'] as $n) {
            $this->ask($this->buyer("$n@example.test"), $l)->assertSessionHasNoErrors();
        }
        [$one, $two] = MarketOrder::withoutGlobalScope('farm')->orderBy('id')->get();
        $this->actingAs($u)->post("/admin/market/orders/{$one->id}/accept")->assertSessionHasNoErrors();
        $this->post("/admin/market/orders/{$two->id}/accept")->assertSessionHasErrors('order');
        $this->post("/admin/market/orders/{$one->id}/cancel", ['reason' => 'Truck broke'])->assertSessionHasNoErrors();
        $this->post("/admin/market/orders/{$two->id}/accept")->assertSessionHasNoErrors();
        $this->assertSame(10.0, Listing::withoutGlobalScope('farm')->first()->quantity);
    }

    public function test_food_with_medicine_in_it_is_not_sold_and_live_animals_carry_the_warning(): void
    {
        [$u, $f] = $this->seller();
        $this->use($f);
        $c = Cycle::create(['name' => 'Layers 1', 'enterprise' => 'layers', 'quantity' => 200, 'started_on' => today()->subDays(200), 'status' => 'active']);
        Treatment::create(['cycle_id' => $c->id, 'date' => today()->subDay(), 'kind' => 'medicine', 'product' => 'X', 'withdrawal_days' => 21, 'milk_egg_withdrawal_days' => 7]);
        $clear = today()->addDays(6);
        $eggs = ['category' => 'eggs', 'title' => 'Eggs', 'unit' => 'tray', 'price' => 4, 'quantity' => 50, 'pickup' => 1, 'cycle_id' => $c->id, 'proof' => 1, 'go' => 'live'];
        $this->actingAs($u)->post('/admin/market', $eggs)->assertSessionHasErrors('ready_on');
        $l = Listing::withoutGlobalScope('farm')->first();
        $this->assertSame('draft', $l->status);
        $this->post("/admin/market/{$l->id}", ['ready_on' => $clear->toDateString()] + $eggs)->assertSessionHasNoErrors();
        $b = $this->buyer();
        $this->actingAs($b)->get($l->path())->assertOk()->assertSee('Order ahead')->assertSee('until '.$clear->format('j M Y'));
        $this->ask($b, $l, ['quantity' => 2, 'wanted_on' => today()->addDay()->toDateString()])->assertSessionHasErrors('wanted_on');
        $this->ask($b, $l, ['quantity' => 2])->assertSessionHasNoErrors();
        $o = MarketOrder::withoutGlobalScope('farm')->first();
        $this->actingAs($u)->post("/admin/market/orders/{$o->id}/accept")->assertSessionHasNoErrors();
        $this->post("/admin/market/orders/{$o->id}/handed")->assertSessionHasErrors('order');
        $this->travel(7)->days();
        $this->post("/admin/market/orders/{$o->id}/handed")->assertSessionHasNoErrors();
        $this->travelBack();
        $hens = $this->sell($u, ['cycle_id' => $c->id, 'title' => 'Old hens']);
        $this->actingAs($b)->get($hens->path())->assertSee('Do not slaughter before '.today()->addDays(20)->format('j F Y'));
        // A disease that must be reported stops everything from that batch.
        Hq::as($f, fn () => Diagnosis::create(['user_id' => $u->id, 'species' => 'layers', 'cycle_id' => $c->id, 'subject' => 'animal', 'images' => [], 'status' => 'done', 'result' => ['notifiable' => true]]));
        $this->actingAs($u)->post("/admin/market/{$hens->id}/live")->assertSessionHasErrors('ready_on');
    }

    public function test_buyers_have_their_own_accounts_without_a_farm(): void
    {
        $this->post('/market/join', ['name' => 'Tariro', 'email' => 't@example.test', 'password' => 'password123', 'place' => 'Harare', 'terms' => 1])->assertRedirect('/market');
        $u = User::where('email', 't@example.test')->first();
        $this->get('/admin')->assertRedirect('/buyer');
        foreach (['/market', '/buyer', '/buyer/orders', '/buyer/saved', '/buyer/chats', '/buyer/notifications'] as $url) {
            $this->get($url)->assertOk();
        }
        [$s] = $this->seller();
        $l = $this->sell($s);
        $this->ask($u, $l)->assertSessionHasErrors('market'); // the address is not confirmed yet
        $u->forceFill(['email_verified_at' => now()])->save();
        $this->ask($u->fresh(), $l)->assertSessionHasNoErrors();
        $this->ask($s, $l)->assertSessionHasErrors('market'); // own farm
        // Near: Marondera is about 70 km from Harare.
        $this->actingAs($u)->get('/market?sort=near')->assertOk()->assertSee('Broilers live')->assertSee(' km');
        $this->post('/logout');
        $this->get("/market/{$l->id}/in")->assertRedirect('/login');
        $this->post('/login', ['email' => 't@example.test', 'password' => 'password123'])->assertRedirect($l->path());
        $this->post('/buyer/farm', ['farm' => 'Tariro Farm'])->assertRedirect('/admin');
        $this->assertSame(1, $u->farms()->count());
    }

    public function test_the_phone_app_has_the_market_too(): void
    {
        $r = $this->postJson('/api/v1/register/buyer', ['name' => 'Tariro', 'email' => 't@example.test', 'password' => 'password123'])->assertCreated();
        $this->assertSame([], $r->json('farms'));
        [$s] = $this->seller();
        $l = $this->sell($s);
        User::where('email', 't@example.test')->update(['email_verified_at' => now()]);
        $u = User::where('email', 't@example.test')->first();
        $page = fn (string $url) => $this->actingAs($u, 'sanctum')->getJson('/api/v1/page?url='.urlencode($url))->assertOk();
        foreach (['/market', $l->path(), '/buyer', '/buyer/orders', '/buyer/saved', '/buyer/notifications'] as $url) {
            $this->assertNotSame('', $page($url)->json('title'), $url);
        }
        $r = $this->actingAs($u, 'sanctum')->postJson('/api/v1/page', ['url' => "/market/{$l->id}/order", 'fields' => json_encode([['quantity', '5'], ['way', 'pickup'], ['name', 'T'], ['phone', '0771112223']])])->assertOk();
        $this->assertStringStartsWith('/buyer/orders/', $r->json('url'));
    }

    public function test_strangers_see_only_what_is_for_sale(): void
    {
        [$u, $f] = $this->seller();
        [$v] = $this->seller('other@example.test');
        $l = $this->sell($u);
        $this->ask($this->buyer(), $l);
        $o = MarketOrder::withoutGlobalScope('farm')->first();
        $this->actingAs($v)->get("/admin/market/{$l->id}")->assertNotFound();
        $this->get("/admin/market/orders/{$o->id}")->assertNotFound();
        $this->get("/buyer/orders/{$o->id}")->assertNotFound();
        $this->post("/admin/market/orders/{$o->id}/accept")->assertNotFound();
        $this->actingAs($u)->post("/admin/market/{$l->id}/pause");
        $this->actingAs($v)->get($l->path())->assertNotFound();
        $this->actingAs($u)->post("/admin/market/{$l->id}/live")->assertSessionHasNoErrors();
        $f->subscription->update(['suspended_at' => now()]);
        $this->actingAs($v)->get('/market')->assertOk()->assertDontSee('Broilers live');
        // A worker has no say over selling.
        $w = $this->buyer('w@example.test');
        $f->subscription->update(['suspended_at' => null]);
        $f->users()->attach($w->id, ['role' => 'worker']);
        $this->actingAs($w)->get('/admin/market')->assertForbidden();
    }

    public function test_the_package_limits_what_is_for_sale_and_can_switch_it_off(): void
    {
        [$u, $f] = $this->seller('h@example.test', 'home');
        Package::where('slug', 'home')->first()->update(['limits' => ['listings' => 1] + Package::where('slug', 'home')->first()->limits]);
        $l = $this->sell($u);
        $again = ['category' => 'goats', 'title' => 'Goats', 'unit' => 'animal', 'price' => 60, 'quantity' => 3, 'pickup' => 1, 'go' => 'live'];
        $this->post('/admin/market', $again)->assertSessionHasErrors('limit');
        $this->assertSame('draft', Listing::withoutGlobalScope('farm')->latest('id')->first()->status);
        $f->subscription->update(['features' => ['market' => false]]);
        $this->app->forgetInstance(\App\Support\Access::class);
        $this->app->forgetScopedInstances();
        $this->get('/admin/market')->assertForbidden();
        $this->assertSame(1, Listing::withoutGlobalScope('farm')->where('status', 'live')->count());
        $this->assertSame($l->id, Listing::withoutGlobalScope('farm')->where('status', 'live')->first()->id);
    }

    public function test_searches_wants_messages_reports_and_the_clock(): void
    {
        [$u, $f] = $this->seller();
        $this->sell($u);
        $b = $this->buyer();
        $this->actingAs($b)->post('/buyer/searches', ['category' => 'goats', 'max' => 80])->assertSessionHasNoErrors();
        $this->post('/buyer/wants', ['category' => 'chickens', 'title' => '50 birds', 'quantity' => 50, 'unit' => 'bird'])->assertSessionHasNoErrors();
        $this->assertTrue(Bell::where('user_id', $u->id)->where('title', 'Wanted: 50 birds')->exists());
        $l = Listing::withoutGlobalScope('farm')->first();
        $want = DB::table('market_wants')->value('id');
        $this->actingAs($u)->get('/admin/market/wanted')->assertOk()->assertSee('50 birds');
        $this->post("/admin/market/wanted/$want", ['listing' => $l->id])->assertSessionHasNoErrors();
        $goats = $this->sell($u, ['category' => 'goats', 'title' => 'Boer goats', 'unit' => 'animal', 'price' => 75, 'quantity' => 4, 'minimum' => 1]);
        $this->assertTrue(Bell::where('user_id', $b->id)->where('title', 'For sale: Boer goats')->exists());
        $this->sell($u, ['category' => 'goats', 'title' => 'Dear goats', 'unit' => 'animal', 'price' => 95, 'quantity' => 4, 'minimum' => 1]);
        $this->assertFalse(Bell::where('user_id', $b->id)->where('title', 'For sale: Dear goats')->exists());
        $this->actingAs($b)->get('/buyer/saved')->assertOk()->assertSee('Broilers live');
        $this->post("/market/{$goats->id}/ask", ['body' => 'What do they weigh?'])->assertRedirect();
        $chat = DB::table('market_chats')->value('id');
        $this->actingAs($u)->get("/admin/market/chats/$chat")->assertOk()->assertSee('What do they weigh?')->assertDontSee('Bea Buyer');
        $this->post("/admin/market/chats/$chat", ['body' => '40 kg'])->assertSessionHasNoErrors();
        $this->actingAs($b)->get("/buyer/chats/$chat")->assertSee('40 kg');
        $this->ask($b, $goats, ['quantity' => 1]);
        $this->travel(4)->days();
        $this->artisan('agriwyze:market')->assertSuccessful();
        $this->assertSame('expired', MarketOrder::withoutGlobalScope('farm')->first()->status);
        $this->travelBack();
        $this->post("/market/{$goats->id}/report", ['reason' => 'Stolen photos'])->assertSessionHasNoErrors();
        $u->forceFill(['is_super' => true])->save();
        $this->actingAs($u)->get('/platform/market')->assertOk()->assertSee('Stolen photos');
        $this->post("/platform/market/take-down/{$goats->id}", ['why' => 'Not your photos'])->assertSessionHasNoErrors();
        $this->post("/admin/market/{$goats->id}/live")->assertSessionHasErrors('ready_on');
        $this->get('/platform/market/orders/'.MarketOrder::withoutGlobalScope('farm')->value('id'))->assertOk();
    }

    public function test_photos_stock_and_named_animals(): void
    {
        Storage::fake();
        [$u, $f] = $this->seller();
        $this->use($f);
        $a = Animal::create(['tag' => 'G1', 'species' => 'goat', 'status' => 'active']);
        $l = $this->sell($u, ['category' => 'goats', 'title' => 'G1', 'unit' => 'animal', 'quantity' => 1, 'minimum' => 1, 'animals' => [$a->id], 'photos' => [UploadedFile::fake()->image('a.jpg', 900, 600), UploadedFile::fake()->image('b.jpg', 900, 600)]]);
        $this->assertCount(2, $l->photos);
        $this->app['auth']->forgetGuards();
        $this->get("/market/photo/{$l->id}/1?s=1")->assertOk()->assertHeader('Content-Type', 'image/webp');
        $b = $this->buyer();
        $this->ask($b, $l, ['quantity' => 1]);
        $o = MarketOrder::withoutGlobalScope('farm')->first();
        $this->actingAs($u)->post("/admin/market/orders/{$o->id}/accept");
        $this->assertSame('sold', Listing::withoutGlobalScope('farm')->first()->status);
        $this->post("/admin/market/orders/{$o->id}/handed");
        $this->use($f);
        $this->assertSame('sold', $a->fresh()->status);
        $this->actingAs($u)->post("/admin/market/{$l->id}", ['category' => 'goats', 'title' => 'G1', 'unit' => 'animal', 'price' => 7, 'quantity' => 0, 'pickup' => 1, 'drop' => [0]])->assertSessionHasNoErrors();
        $this->assertCount(1, Listing::withoutGlobalScope('farm')->first()->photos);
        $this->assertCount(2, Storage::allFiles('market'));
    }
}
