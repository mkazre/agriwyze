<?php

namespace Tests\Feature;

use App\Jobs\FetchWeather;
use App\Support\Place;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** The farm's address and pin, and that the weather follows the pin. No test calls the outside world. */
class PlaceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['maps.on' => true]);
    }

    private function hit(string $name, float $lat, float $lon, string $code = 'ZW', array $more = []): array
    {
        return ['properties' => $more + ['name' => $name, 'city' => 'Bindura', 'country' => $code === 'ZW' ? 'Zimbabwe' : 'Elsewhere', 'countrycode' => $code], 'geometry' => ['coordinates' => [$lon, $lat]]];
    }

    public function test_the_weather_comes_from_the_pin_and_not_the_district(): void
    {
        [$user, $farm] = $this->farm();
        $this->actingAs($user)->post('/admin/place', ['region' => 'Harare'])->assertSessionHasNoErrors();
        $this->assertSame('Harare', $farm->fresh()->weather_place);
        $this->get('/admin/settings')->assertOk()->assertSee('Pin your farm')->assertSee('data-map', false);

        // Pinned near Bindura, with the district still saying Harare.
        config(['weather.on' => true, 'weather.contact' => 'x@example.test', 'queue.default' => 'database']);
        Queue::fake();
        $this->post('/admin/place', ['region' => 'Harare', 'street' => 'Plot 12, Shamva Road', 'latitude' => -17.3019, 'longitude' => 31.3306])->assertRedirect('/admin/settings')->assertSessionHasNoErrors();
        $f = $farm->fresh();
        $this->assertSame('-17.30,31.35', $f->weather_key);
        $this->assertStringStartsWith('your farm, near ', $f->weather_place);
        $this->assertSame('Plot 12, Shamva Road', $f->street);
        $this->assertEqualsWithDelta(-17.3019, $f->latitude, 1e-6);
        Queue::assertPushed(FetchWeather::class, 1);

        // Changing the district later does not move the weather away from the pin. Removing the pin does.
        $this->post('/admin/place', ['region' => 'Mutare', 'latitude' => -17.3019, 'longitude' => 31.3306]);
        $this->assertSame('-17.30,31.35', $farm->fresh()->weather_key);
        $this->post('/admin/place', ['region' => 'Mutare', 'latitude' => '', 'longitude' => ''])->assertSessionHasNoErrors();
        $this->assertSame('Mutare', $farm->fresh()->weather_place);
    }

    public function test_bad_coordinates_are_refused_and_old_settings_keep_the_pin(): void
    {
        [$user, $farm] = $this->farm();
        $this->actingAs($user);
        $this->post('/admin/place', ['latitude' => -17.3])->assertSessionHasErrors('longitude');
        $this->post('/admin/place', ['latitude' => 95, 'longitude' => 31])->assertSessionHasErrors('latitude');
        $this->post('/admin/place', ['region' => 'Harare', 'latitude' => -17.3019, 'longitude' => 31.3306]);
        $this->post('/admin/settings', ['name' => 'New name'])->assertSessionHasNoErrors();
        $this->assertSame(['New name', 'Harare', '-17.30,31.35'], array_values($farm->fresh()->only('name', 'region', 'weather_key')));
        $this->assertSame('Bindura', Place::nearest(-17.3019, 31.3306));
        $this->assertNull(Place::nearest(-45, 0), 'Nothing near in the open sea.');
    }

    public function test_an_address_is_found_remembered_and_sent_without_the_farm(): void
    {
        [$user, $farm] = $this->farm();
        $farm->update(['region' => 'Bindura', 'latitude' => -17.301234, 'longitude' => 31.330567]);
        Http::fake(fn ($r) => Http::response(['features' => str_contains($r['q'], 'Plot') ? [] : [$this->hit('Shamva Road', -17.31, 31.34, 'AU'), $this->hit('Shamva Road', -17.302, 31.331)]]));
        $this->actingAs($user);
        $r = $this->getJson('/admin/place/find?q='.urlencode('Plot 12, Shamva Road, Bindura'))->assertOk()->json();
        $this->assertFalse($r['exact'], 'The plot is not on the map, its road is.');
        $this->assertSame([['name' => 'Shamva Road', 'about' => 'Bindura, Zimbabwe', 'lat' => -17.302, 'lon' => 31.331]], $r['places'], 'Our own country only.');
        $this->getJson('/admin/place/find?q='.urlencode('Plot 12, Shamva Road, Bindura'))->assertOk();
        Http::assertSentCount(2);
        Http::assertNotSent(fn ($r) => str_contains($r->url(), '301234') || str_contains($r->url(), urlencode($user->email)) || str_contains($r->url(), rawurlencode($farm->name)));
    }

    public function test_our_own_list_helps_when_the_search_is_down(): void
    {
        [$user] = $this->farm();
        Http::fake(fn () => Http::response('', 503));
        $r = $this->actingAs($user)->getJson('/admin/place/find?q=Marondera')->assertOk()->json();
        $this->assertSame('Marondera', $r['places'][0]['name']);
        $this->assertSame([], $this->getJson('/admin/place/find?q=Zzzzqq')->assertOk()->json('places'));
    }

    public function test_the_phone_the_package_switch_and_the_public_map(): void
    {
        [$user, $farm] = $this->farm();
        $this->actingAs($user);
        $head = ['X-Farm-Id' => $farm->id];
        $this->postJson('/api/v1/place', ['region' => 'Bindura', 'latitude' => -17.3019, 'longitude' => 31.3306], $head)->assertOk()->assertJsonPath('latitude', -17.3019)->assertJsonPath('map', true);
        $this->getJson('/api/v1/place', $head)->assertOk()->assertJsonPath('region', 'Bindura');
        $farm->subscription()->first()->update(['features' => ['map' => false]]);
        $this->app->forgetScopedInstances();
        $this->assertNotSame(200, $this->getJson('/admin/place/find?q=Harare')->status());
        $this->get('/admin/settings')->assertOk()->assertDontSee('data-map', false)->assertSee('Latitude');
        $this->get('/map?lat=-17.3&lon=31.3&pinned=1')->assertOk()->assertSee('OpenStreetMap')->assertDontSee($farm->name);
        $this->get('/map?lat=999')->assertStatus(302);
    }

    public function test_a_worker_cannot_see_or_move_the_pin(): void
    {
        [, $farm] = $this->farm();
        $worker = \App\Models\User::factory()->create();
        $farm->users()->attach($worker, ['role' => 'worker']);
        $this->actingAs($worker)->post('/admin/place', ['latitude' => 1, 'longitude' => 1])->assertForbidden();
        $this->getJson('/api/v1/place', ['X-Farm-Id' => $farm->id])->assertForbidden();
        $this->assertNull($farm->fresh()->latitude);
    }
}
