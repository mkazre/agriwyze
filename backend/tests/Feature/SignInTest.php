<?php

namespace Tests\Feature;

use App\Mail\Notice;
use App\Models\Farm;
use App\Models\LoginToken;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class SignInTest extends TestCase
{
    private function online(): void
    {
        config(['farm.subdomains' => true, 'farm.domain' => 'agri.test', 'app.url' => 'http://agri.test', 'app.env' => 'testing']);
        \Illuminate\Support\Facades\URL::forceRootUrl(null);
    }

    public function test_email_and_password_lead_to_the_persons_own_address(): void
    {
        [$user, $farm] = $this->farm('ann@example.test');
        [, $other] = $this->farm('ben@example.test');
        $this->online();
        $to = $this->post('http://agri.test/login', ['email' => 'ANN@example.test', 'password' => 'password123'])->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith("http://{$farm->subdomain}.agri.test/enter?pass=", $to);
        $this->assertGuest();
        // The pass works on its own farm only, and only once.
        $this->get(str_replace($farm->subdomain, $other->subdomain, $to))->assertRedirect(); 
        $this->assertGuest();
        $this->get($to)->assertRedirect('/admin');
        $this->assertAuthenticatedAs($user);
        $this->get("http://{$farm->subdomain}.agri.test/admin")->assertOk()->assertSee($farm->name);
        $this->get("http://{$other->subdomain}.agri.test/admin")->assertForbidden();
        auth()->logout();
        $this->get($to);
        $this->assertGuest();
    }

    public function test_expired_pass_and_unknown_address(): void
    {
        [, $farm] = $this->farm('ann@example.test');
        $this->online();
        $to = $this->post('http://agri.test/login', ['email' => 'ann@example.test', 'password' => 'password123'])->headers->get('Location');
        $this->travel(2)->minutes();
        $this->get($to);
        $this->assertGuest();
        $this->get('http://nobody.agri.test/admin')->assertNotFound()->assertSee('no farm at this address');
        $this->get("http://{$farm->subdomain}.agri.test/platform")->assertNotFound();
        $this->get("http://{$farm->subdomain}.agri.test/register")->assertRedirect('http://agri.test/register');
    }

    public function test_someone_with_two_farms_chooses(): void
    {
        [$user, $a] = $this->farm('ann@example.test');
        [, $b] = $this->farm('ben@example.test');
        $b->users()->attach($user->id, ['role' => 'worker']);
        $this->online();
        $this->post('http://agri.test/login', ['email' => 'ann@example.test', 'password' => 'password123'])->assertRedirect();
        $this->get('http://agri.test/choose')->assertOk()->assertSee($a->name)->assertSee($b->name);
        $to = $this->post('http://agri.test/choose', ['farm' => $b->id])->headers->get('Location');
        $this->assertStringContainsString("{$b->subdomain}.agri.test/enter", $to);
    }

    public function test_code_by_email_works_once_and_stops_guessing(): void
    {
        [$user, $farm] = $this->farm('ann@example.test');
        Mail::fake();
        $this->postJson('/api/v1/login/code', ['email' => 'nobody@example.test'])->assertOk();
        Mail::assertNothingQueued();
        $this->postJson('/api/v1/login/code', ['email' => 'ann@example.test'])->assertOk();
        $code = null;
        Mail::assertQueued(Notice::class, function ($m) use (&$code) {
            $code = $m->code;

            return true;
        });
        $wrong = $code === '000000' ? '111111' : '000000';
        $this->postJson('/api/v1/login/check', ['email' => 'ann@example.test', 'code' => $wrong])->assertStatus(422);
        $this->postJson('/api/v1/login/check', ['email' => 'ann@example.test', 'code' => $code])->assertOk()->assertJsonPath('farms.0.id', $farm->id)->assertJsonStructure(['token', 'farms' => [['address']]]);
        $this->postJson('/api/v1/login/check', ['email' => 'ann@example.test', 'code' => $code])->assertStatus(422);
        \App\Http\Controllers\AuthController::sendCode('ann@example.test');
        LoginToken::where('kind', 'code')->update(['attempts' => 5, 'hash' => hash_hmac('sha256', '123456', config('app.key'))]);
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        \App\Http\Controllers\AuthController::checkCode('ann@example.test', '123456');
    }

    public function test_signing_up_makes_an_instance_with_a_trial_and_starts_the_questions(): void
    {
        $this->post('/register', ['name' => 'Rudo', 'farm' => 'Green Acres', 'email' => 'rudo@example.test', 'password' => 'password123', 'purpose' => 'home', 'experience' => 'new', 'package' => 'home', 'terms' => '1'])->assertRedirect('/admin');
        $farm = Farm::where('subdomain', 'green-acres')->firstOrFail();
        $this->assertSame('trial', $farm->subscription->state());
        $this->get('/admin')->assertRedirect('/admin/welcome');
        $this->get('/admin/welcome')->assertOk()->assertSee('My family');
        $this->post('/admin/welcome', ['purpose' => 'home', 'experience' => 'new', 'region' => 'Goromonzi', 'enterprises' => ['layers'], 'running' => ['layers' => 10]])->assertRedirect('/admin?tour=hello');
        $this->get('/admin?tour=hello')->assertOk()->assertSee('Welcome, Rudo');
        $this->use($farm);
        $this->assertSame(10, (int) \App\Models\Cycle::first()->quantity);
        $this->assertSame(1, User::first()->fresh()->level);
        // A second farm with the same name gets its own address.
        $this->post('/logout');
        $this->post('/register', ['name' => 'T', 'farm' => 'Green Acres', 'email' => 't@example.test', 'password' => 'password123', 'terms' => '1'])->assertRedirect();
        $this->assertNotNull(Farm::where('subdomain', 'green-acres-2')->first());
    }
}
