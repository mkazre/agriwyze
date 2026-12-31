<?php

namespace Tests\Feature;

use App\Jobs\RunDiagnosis;
use App\Jobs\SendFarmMail;
use App\Mail\FarmMail;
use App\Mail\Notice;
use App\Models\Alert;
use App\Models\Cycle;
use App\Models\Lead;
use App\Models\PlatformSetting;
use App\Models\Reminder;
use App\Models\Subscription;
use App\Models\Task;
use App\Models\User;
use App\Services\Updates;
use App\Support\Access;
use App\Support\Postman;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class EmailsTest extends TestCase
{
    private User $u;

    private $farm;

    private Cycle $hens;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-02-03 05:31', 'Africa/Harare')); // a Wednesday
        [$this->u, $this->farm] = $this->farm();
        $this->use($this->farm);
        $this->hens = Cycle::create(['enterprise' => 'layers', 'name' => 'House A', 'started_on' => today()->subDays(60), 'start_age' => 150, 'quantity' => 100, 'status' => 'active', 'programme_at' => now()]);
    }

    private function sent(): array
    {
        return Mail::sent(FarmMail::class)->map(fn ($m) => [$m->to[0]['address'], $m->kind, $m->data['subject']])->all();
    }

    private function person(string $role, string $email): User
    {
        $p = User::create(['name' => ucfirst($role), 'email' => $email, 'password' => 'password123']);
        $p->forceFill(['email_verified_at' => now()])->save();
        $this->farm->users()->attach($p->id, ['role' => $role]);

        return $p;
    }

    public function test_the_morning_plan_comes_once_at_the_farms_own_time(): void
    {
        Mail::fake();
        Task::create(['title' => 'Deworm the hens', 'due_on' => today(), 'priority' => 'high', 'cycle_id' => $this->hens->id]);
        Reminder::create(['title' => 'Feed the hens', 'time' => '06:00', 'repeat' => 'daily', 'starts_on' => today()->subDay()]);
        $this->hens->dailyRecords()->create(['date' => today()->subDay(), 'eggs' => 80, 'deaths' => 1, 'feed_kg' => 11.5]);

        $this->travelTo(Carbon::parse('2027-02-03 05:29', 'Africa/Harare'));
        $this->assertSame(0, app(Updates::class)->due());
        $this->travelTo(Carbon::parse('2027-02-03 05:31', 'Africa/Harare'));
        $this->assertSame(1, app(Updates::class)->due());
        $this->assertSame(0, app(Updates::class)->due(), 'never twice');
        $m = Mail::sent(FarmMail::class)->sole();
        $html = $m->render();
        foreach (['Deworm the hens', 'Important', 'Feed the hens', '06:00', 'House A', 'Yesterday on your farm', '80', 'data:image/png;base64', 'emails/stop/', '/go/'.$this->farm->id] as $part) {
            $this->assertStringContainsString($part, $html);
        }
        $this->assertStringNotContainsStringIgnoringCase('claude', $html);

        // Another farm in another place gets it in its own morning.
        $this->farm->update(['timezone' => 'America/Sao_Paulo']);
        DB::table('farm_mails')->delete();
        $this->assertSame(0, app(Updates::class)->due());
        $this->travelTo(Carbon::parse('2027-02-03 05:30', 'America/Sao_Paulo'));
        $this->assertSame(1, app(Updates::class)->due());
    }

    public function test_a_reminder_comes_at_its_minute_unless_it_is_done(): void
    {
        Mail::fake();
        DB::table('farm_user')->update(['mail_daily' => false]);
        $r = Reminder::create(['title' => 'Collect eggs', 'details' => 'Second round', 'time' => '11:00', 'repeat' => 'daily', 'starts_on' => today()]);
        $done = Reminder::create(['title' => 'Give water', 'time' => '11:00', 'repeat' => 'daily', 'starts_on' => today()]);
        Reminder::create(['title' => 'Not today', 'time' => '11:00', 'repeat' => 'once', 'starts_on' => today()->addDay()]);
        $done->tick(today()->toDateString());
        $this->travelTo(Carbon::parse('2027-02-03 10:59', 'Africa/Harare'));
        app(Updates::class)->due();
        $this->assertSame([], $this->sent());
        $this->travelTo(Carbon::parse('2027-02-03 11:00', 'Africa/Harare'));
        app(Updates::class)->due();
        app(Updates::class)->due();
        $this->assertSame([[$this->u->email, 'timed', '11:00 Collect eggs']], $this->sent());
        $this->travelTo(Carbon::parse('2027-02-04 11:00', 'Africa/Harare'));
        app(Updates::class)->due();
        $this->assertCount(2, array_filter($this->sent(), fn ($s) => str_contains($s[2], '11:00')), 'and again the next day');
        $this->assertNotNull($r);
    }

    public function test_the_evening_check_comes_only_when_something_is_open(): void
    {
        Mail::fake();
        $this->travelTo(Carbon::parse('2027-02-03 17:30', 'Africa/Harare'));
        DB::table('farm_user')->update(['mail_daily' => false]);
        $t = Task::create(['title' => 'Mend the gate', 'due_on' => today(), 'completed_at' => now()]);
        app(Updates::class)->due();
        $this->assertSame([], $this->sent());
        DB::table('farm_mails')->delete();
        $t->update(['completed_at' => null]);
        app(Updates::class)->due();
        $this->assertSame([[$this->u->email, 'evening', '1 job still open today']], $this->sent());
    }

    public function test_the_weekly_report_compares_two_weeks_and_money_is_only_for_those_who_may_see_it(): void
    {
        foreach (range(1, 14) as $d) {
            $this->hens->dailyRecords()->create(['date' => today()->subDays($d), 'eggs' => $d <= 7 ? 90 : 60, 'feed_kg' => 11]);
        }
        $id = fn ($c) => \App\Models\Account::where('code', $c)->value('id');
        $this->actingAs($this->u, 'web')->post('/admin/finance/cash', ['direction' => 'in', 'memo' => 'Trays', 'amount' => '321', 'date' => today()->subDay()->toDateString(), 'account_id' => $id('4000'), 'cash_id' => $id('1000')])->assertSessionHasNoErrors();
        $cells = fn ($user) => collect(collect(app(Updates::class)->make($this->farm, $user, 'weekly')['blocks'])->firstWhere('type', 'stats')['cells'])->keyBy('label');
        $owner = $cells($this->u);
        $this->assertSame(['630', '50% more', 'good'], [$owner['Eggs']['value'], $owner['Eggs']['note'], $owner['Eggs']['tone']]);
        $this->assertSame('$321.00', $owner['Income']['value']);
        $worker = $this->person('worker', 'worker@example.test');
        $this->assertArrayNotHasKey('Income', $cells($worker)->all());
        $this->assertStringNotContainsString('$', json_encode(app(Updates::class)->make($this->farm, $worker, 'weekly')));
        $this->assertNull(app(Updates::class)->make($this->farm, User::factory()->create(), 'weekly'), 'nothing for strangers');

        Mail::fake();
        DB::table('farm_user')->update(['mail_daily' => false]);
        $this->travelTo(Carbon::parse('2027-02-08 06:31', 'Africa/Harare')); // Monday
        app(Updates::class)->due();
        $this->assertCount(2, array_filter($this->sent(), fn ($s) => $s[1] === 'weekly'));
    }

    public function test_warnings_go_out_at_once_and_choices_packages_and_ended_accounts_are_respected(): void
    {
        Mail::fake();
        Alert::create(['level' => 'critical', 'title' => 'House A is too hot', 'body' => '34 °C', 'cycle_id' => $this->hens->id]);
        $this->assertSame([[$this->u->email, 'alerts', 'Act now: House A is too hot']], $this->sent());

        $this->actingAs($this->u, 'web')->get('/admin/emails')->assertOk()->assertSee('Morning plan');
        $this->post('/admin/emails', ['mail_at' => '04:45', 'mail_weekly' => '1', 'timezone' => 'Africa/Nairobi'])->assertSessionHasNoErrors();
        $row = DB::table('farm_user')->where('user_id', $this->u->id)->first();
        $this->assertSame([0, 0, 1, '04:45'], [(int) $row->mail_alerts, (int) $row->mail_daily, (int) $row->mail_weekly, $row->mail_at]);
        $this->assertSame('Africa/Nairobi', $this->farm->fresh()->timezone);
        $this->use($this->farm->fresh());
        Alert::create(['level' => 'critical', 'title' => 'Again']);
        $this->assertCount(1, $this->sent());

        Task::create(['title' => 'Mend the gate', 'due_on' => today()]);
        $make = fn () => app(Updates::class)->make($this->farm->fresh(), $this->u, 'daily');
        $this->assertNotNull($make());
        $s = Subscription::where('farm_id', $this->farm->id)->first();
        $s->update(['features' => ['mail.daily' => false]]);
        app(Access::class)->forget();
        $this->assertNull($make());
        $s->update(['features' => null, 'suspended_at' => now()]);
        app(Access::class)->forget();
        $this->assertNull($make());
    }

    public function test_an_email_can_be_stopped_without_signing_in(): void
    {
        Task::create(['title' => 'Mend the gate', 'due_on' => today()]);
        $m = new FarmMail($this->farm, $this->u, 'daily', app(Updates::class)->make($this->farm, $this->u, 'daily'));
        $url = trim($m->headers()->text['List-Unsubscribe'], '<>');
        $path = substr($url, strlen(rtrim(config('app.url'), '/')));
        $this->get($path)->assertOk()->assertSee('Stop this email?');
        $this->assertTrue((bool) DB::table('farm_user')->where('user_id', $this->u->id)->value('mail_daily'), 'opening the link is not enough');
        $this->post($path)->assertOk();
        $row = DB::table('farm_user')->where('user_id', $this->u->id)->first();
        $this->assertSame([0, 1], [(int) $row->mail_daily, (int) $row->mail_weekly]);
        $this->get(str_replace('/daily', '/weekly', $path))->assertForbidden();
        $this->actingAs($this->u, 'web')->get("/go/{$this->farm->id}?to=/admin/emails")->assertRedirect('/admin/emails');
        $this->get("/go/{$this->farm->id}?to=//evil.example")->assertNotFound();
        $this->get('/go/99999?to=/admin')->assertNotFound();
    }

    public function test_the_mailbox_is_set_in_the_panel_and_its_password_is_never_shown(): void
    {
        $this->u->forceFill(['is_super' => true])->save();
        $this->assertFalse(Postman::ready());
        $form = ['mail_host' => 'mail.example.test', 'mail_port' => 465, 'mail_user' => 'no-reply@example.test', 'mail_name' => 'Agriwyze', 'mail_hourly' => 100];
        $this->actingAs($this->u, 'web')->post('/platform/settings/mail', $form)->assertSessionHasErrors('mail_pass');
        $this->post('/platform/settings/mail', $form + ['mail_pass' => 'Very-secret-9'])->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('Very-secret-9', PlatformSetting::pluck('value')->join(' '));
        $this->get('/platform/settings')->assertOk()->assertDontSee('Very-secret-9')->assertSee('no-reply@example.test');
        $this->post('/platform/settings/mail', $form)->assertSessionHasNoErrors(); // an empty box keeps it
        $this->assertTrue(Postman::ready());
        Postman::apply();
        $this->assertSame(['smtp', 'smtps', 'Very-secret-9', 'no-reply@example.test'], [config('mail.default'), config('mail.mailers.smtp.scheme'), config('mail.mailers.smtp.password'), config('mail.from.address')]);
        $this->assertInstanceOf(\Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport::class, app('mail.manager')->createSymfonyTransport(config('mail.mailers.smtp')));
    }

    public function test_short_emails_carry_the_brand_and_the_company_details(): void
    {
        PlatformSetting::put('company', 'Agri Test Ltd');
        PlatformSetting::put('address', "1 Main Road\nHarare");
        $html = (new Notice('Your sign-in code', ['Type this code.'], code: '123456'))->render();
        foreach (['123456', 'Agri Test Ltd', '1 Main Road, Harare', 'data:image/png;base64'] as $part) {
            $this->assertStringContainsString($part, $html);
        }
    }

    public function test_scans_and_farm_emails_have_their_own_lines(): void
    {
        Queue::fake();
        RunDiagnosis::dispatch(1, 1);
        SendFarmMail::dispatch(1, 1, 'daily');
        Queue::assertPushedOn('doctor', RunDiagnosis::class);
        Queue::assertPushedOn('mail', SendFarmMail::class);
        $this->assertStringContainsString("'default,mail'", file_get_contents(base_path('cron.php')));
    }

    public function test_the_guides_are_behind_the_sign_in_and_the_public_pages_explain_them(): void
    {
        foreach (['/feeding', '/seasons', '/builder', '/calculators', '/contact', '/'] as $p) {
            $this->get($p)->assertOk()->assertSee('agriwyze-logo-white.svg');
        }
        foreach (['/feeding/broilers' => '/feeding', '/seasons/3' => '/seasons', '/builder/fish?heads=3000' => '/builder', '/tools/break-even' => '/calculators'] as $old => $new) {
            $this->get($old)->assertRedirect($new);
        }
        foreach (['/admin/feeding/broilers', '/admin/season', '/admin/builder/fish', '/admin/tools/break-even'] as $p) {
            $this->get($p)->assertRedirect('/login');
        }
        $this->actingAs($this->u, 'web')->get('/feeding/broilers')->assertRedirect('/admin/feeding/broilers');
        $this->get('/tools/break-even')->assertRedirect('/admin/tools/break-even');
    }

    public function test_the_contact_page_shows_our_details_and_keeps_messages(): void
    {
        Mail::fake();
        foreach (['company' => 'Agri Test Ltd', 'email' => 'help@example.test', 'phone' => '+263 77 111 2222', 'address' => '1 Main Road', 'hours' => 'Weekdays'] as $k => $v) {
            PlatformSetting::put($k, $v);
        }
        $this->get('/contact')->assertOk()->assertSee('+263 77 111 2222')->assertSee('1 Main Road')->assertSee('Weekdays');
        $this->post('/contact', ['name' => 'Rudo', 'contact' => 'rudo@example.test', 'about' => 'My account', 'message' => 'Hello <b>there</b>'])->assertSessionHas('ok');
        $this->post('/contact', ['name' => 'Bot', 'contact' => 'x', 'message' => 'spam', 'website' => 'http://spam'])->assertSessionHas('ok');
        $this->assertSame(1, Lead::count());
        Mail::assertQueued(Notice::class, 1);
        $this->u->forceFill(['is_super' => true])->save();
        $this->actingAs($this->u, 'web')->get('/platform/messages')->assertOk()->assertSee('Rudo')->assertDontSee('<b>there</b>', false);
        $this->post('/platform/messages/'.Lead::first()->id);
        $this->assertNotNull(Lead::first()->done_at);
    }
}
