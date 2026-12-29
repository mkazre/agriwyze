<?php

namespace Tests\Feature;

use App\Models;
use App\Models\Package;
use App\Models\User;
use App\Support\Access;
use App\Support\Catalog;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AccessTest extends TestCase
{
    public function test_every_farm_route_is_in_the_package_register(): void
    {
        $missing = [];
        foreach (Route::getRoutes() as $r) {
            if (in_array('farm', $r->gatherMiddleware(), true)) {
                foreach (array_diff($r->methods(), ['HEAD']) as $m) {
                    [$known, $needs] = Catalog::forRoute($m, $r->uri());
                    $known ?: $missing[] = "$m {$r->uri()}";
                    foreach ($needs as $f) {
                        str_contains($f, '{') || $this->assertContains($f, Catalog::keys(), "$m {$r->uri()} needs an unknown feature");
                    }
                }
            }
        }
        $this->assertSame([], $missing, 'These pages could slip past the packages.');
    }

    public function test_menu_features_exist_and_menu_pages_open_for_every_package(): void
    {
        foreach (\App\Support\Menu::farm() as [, $links]) {
            foreach ($links as $l) {
                $l[4] === null || $this->assertContains($l[4], Catalog::keys());
            }
        }
        foreach (['home', 'grower', 'commercial'] as $slug) {
            [$user, $farm] = $this->farm("$slug@example.test", $slug);
            $this->use($farm);
            $links = collect(\App\Support\Menu::allowed())->flatMap(fn ($s) => $s[1]);
            $this->assertGreaterThan(8, $links->count());
            foreach ($links as $l) {
                $r = $this->actingAs($user)->get($l[0]);
                $this->assertSame(200, $r->status(), "$slug $l[0]: ".strip_tags((string) $r->exception?->getMessage()));
            }
        }
    }

    public function test_switching_a_feature_off_closes_it_on_web_phone_and_offline_queue(): void
    {
        [$user, $farm] = $this->farm('a@example.test', 'grower');
        $this->actingAs($user)->get('/admin/doctor')->assertOk();
        $p = Package::where('slug', 'grower')->first();
        $p->update(['features' => array_values(array_diff($p->features, ['doctor', 'finance.cash']))]);
        app(Access::class)->forget();
        $this->get('/admin/doctor')->assertForbidden()->assertSee('not in your package');
        $this->get('/admin')->assertOk()->assertDontSee('href="/admin/doctor"', false);
        $token = $user->createToken('t')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/scans')->assertForbidden()->assertJsonPath('code', 'package');
        $this->withToken($token)->postJson('/api/v1/sync', ['actions' => [['uuid' => '7b0e0c52-7f3a-4d5c-9b1e-0f6f2b8c9d10', 'type' => 'money', 'data' => ['direction' => 'in']]]])->assertOk()->assertJsonPath('results.0.ok', false);
        // An exception for one customer wins over the package.
        $farm->subscription->update(['features' => ['doctor' => true]]);
        app(Access::class)->forget();
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/scans')->assertOk();
    }

    public function test_limits_hold_however_a_record_is_made(): void
    {
        [$user, $farm] = $this->farm();
        $farm->subscription->update(['limits' => ['batches' => 1, 'batch_size' => 100, 'm.tasks' => 500, 'users' => 1, 'm.contacts' => 0]]);
        app(Access::class)->forget();
        $new = ['enterprise' => 'broilers', 'name' => 'B', 'started_on' => today()->toDateString()];
        $this->actingAs($user)->post('/admin/cycles', $new + ['quantity' => 101])->assertSessionHasErrors();
        $this->post('/admin/cycles', $new + ['quantity' => 100])->assertSessionHasNoErrors();
        $this->post('/admin/cycles', $new + ['quantity' => 50])->assertSessionHasErrors('limit');
        $this->use($farm);
        $this->assertSame(1, Models\Cycle::count());
        $this->post('/admin/m/contacts', ['name' => 'X', 'kind' => 'customer', 'terms_days' => 7])->assertSessionHasErrors('limit');
        $this->post('/admin/settings/users', ['name' => 'W', 'email' => 'w@example.test', 'password' => 'password123', 'role' => 'worker'])->assertSessionHasErrors('limit');
        $this->assertNull(User::where('email', 'w@example.test')->first());
    }

    public function test_subscription_states(): void
    {
        [$user, $farm] = $this->farm();
        $s = $farm->subscription;
        $this->assertSame('trial', $s->state());
        $s->update(['trial_ends_at' => now()->subDay()]);
        app(Access::class)->forget();
        $this->actingAs($user)->get('/admin/finance')->assertOk()->assertSee('subscription has ended');
        $this->post('/admin/m/contacts', ['name' => 'X', 'kind' => 'customer', 'terms_days' => 7])->assertRedirect('/admin/billing');
        $this->get('/admin/billing')->assertOk();
        // People can still reach us.
        $this->post('/admin/support', ['body' => 'Help me pay'])->assertSessionHasNoErrors();
        $this->assertSame(1, Models\Ticket::count());
        $s->update(['period_start' => now()->subMonth(), 'period_end' => now()->subDay()]);
        $this->assertSame('grace', $s->fresh()->state());
        $s->update(['suspended_at' => now(), 'suspended_reason' => 'Unpaid order']);
        app(Access::class)->forget();
        $this->get('/admin')->assertStatus(402)->assertSee('Unpaid order');
        $this->get('/admin/support')->assertOk();
    }

    public function test_super_admin_panel_is_hidden_and_every_page_opens(): void
    {
        [$user, $farm] = $this->farm();
        $this->actingAs($user)->get('/platform')->assertNotFound();
        $this->get('/platform/packages')->assertNotFound();
        $user->forceFill(['is_super' => true])->save();
        $this->use($farm);
        $ticket = Models\Ticket::create(['farm_id' => $farm->id, 'user_id' => $user->id, 'subject' => 'Q']);
        $supplier = Models\Supplier::create(['name' => 'S']);
        $product = Models\Product::create(['sku' => 'A', 'name' => 'P', 'category' => 'feed', 'pack_size' => 50, 'pack_unit' => 'kg', 'price' => 20, 'fulfilment' => 'supplier', 'supplier_id' => $supplier->id]);
        $order = Models\Order::create(['number' => 'S1', 'farm_id' => $farm->id, 'user_id' => $user->id, 'contact_name' => 'A', 'phone' => '1', 'address' => 'x', 'subtotal' => 1, 'total' => 1]);
        foreach (['', '/start', '/packages', '/packages/new', '/packages/'.Package::first()->id, '/customers', "/customers/{$farm->id}", '/payments', '/suppliers', '/suppliers/new', "/suppliers/{$supplier->id}", '/products', '/products/new', "/products/{$product->id}", '/orders', "/orders/{$order->id}", '/reports', '/settings', '/tickets', "/tickets/{$ticket->id}"] as $page) {
            $r = $this->get('/platform'.$page);
            $this->assertSame(200, $r->status(), "/platform$page: ".$r->exception?->getMessage());
        }
        $this->get('/platform?tour=hello')->assertSee('Guided tour');
        $this->get('/platform/books')->assertRedirect('/admin');
        $this->get('/admin')->assertOk();
        $this->get('/admin/finance')->assertOk();
    }

    public function test_super_admin_builds_a_package_with_any_switch_and_limit(): void
    {
        [$user, $farm] = $this->farm();
        $user->forceFill(['is_super' => true])->save();
        $this->actingAs($user)->post('/platform/packages', ['name' => 'Tiny', 'price_month' => 1, 'price_year' => 10, 'trial_days' => 3, 'grace_days' => 1, 'sort' => 1, 'public' => 1, 'features' => ['batches', 'records'], 'limits' => ['batches' => 2, 'scans' => '']])->assertSessionHasNoErrors();
        $p = Package::where('slug', 'tiny')->firstOrFail();
        $this->assertTrue($p->includes('batches'));
        $this->assertFalse($p->includes('doctor'));
        $this->assertSame(2, $p->limits['batches']);
        $this->assertNull($p->limits['scans']);
        $this->post("/platform/customers/{$farm->id}/plan", ['package_id' => $p->id, 'interval' => 'month', 'price' => 1])->assertSessionHasNoErrors();
        $this->post("/platform/customers/{$farm->id}/exceptions", ['features' => ['doctor' => 'on'], 'limits' => ['batches' => 'none', 'scans' => '5']])->assertSessionHasNoErrors();
        $s = $farm->subscription->fresh();
        $this->assertTrue($s->allows('doctor'));
        $this->assertNull($s->limit('batches'));
        $this->assertSame(5, $s->limit('scans'));
        $this->delete("/platform/packages/{$p->id}")->assertSessionHasErrors();
    }
}
