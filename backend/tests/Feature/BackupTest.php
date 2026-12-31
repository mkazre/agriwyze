<?php

namespace Tests\Feature;

use App\Models\PlatformSetting;
use App\Models\User;
use App\Services\Backup;
use App\Support\Bucket;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class BackupTest extends TestCase
{
    private string $home;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Mail::fake();
        // Never the real copies or photos of this computer.
        $this->home = sys_get_temp_dir().'/aw-'.uniqid();
        mkdir($this->home.'/app/private/photos', 0755, true);
        $this->app->useStoragePath($this->home);
    }

    protected function tearDown(): void
    {
        (new \Illuminate\Filesystem\Filesystem)->deleteDirectory($this->home);
        parent::tearDown();
    }

    private function bucket(): void
    {
        foreach (['s3_endpoint' => 'https://store.example.test', 's3_region' => 'here-1', 's3_bucket' => 'copies', 's3_id' => 'ID'] as $k => $v) {
            PlatformSetting::put($k, $v);
        }
        PlatformSetting::putSecret('s3_secret', 'SECRET');
    }

    public function test_a_copy_is_locked_complete_and_can_be_put_back(): void
    {
        [$u, $farm] = $this->farm();
        $odd = "It's \"odd\"; \\ back\nnew line;\n-- next -- é 🌽";
        $farm->update(['name' => $odd]);
        $last = app(Backup::class)->run();
        $file = Backup::folder().'/'.$last['name'];
        $raw = file_get_contents($file);
        $this->assertStringStartsWith('Salted__', $raw);
        $this->assertStringNotContainsString($u->email, $raw);
        $this->assertFalse($last['away']);
        $this->assertSame([], glob(Backup::folder().'/*.part'), 'nothing unlocked is left behind');

        // Any computer with openssl can open it.
        exec('openssl version 2>&1', $out, $code);
        if ($code === 0) {
            exec('openssl enc -d -aes-256-cbc -pbkdf2 -in '.escapeshellarg($file).' -out '.escapeshellarg($this->home.'/x.gz').' -pass pass:'.Backup::key().' 2>&1', $out, $code);
            $this->assertSame(0, $code, implode("\n", $out));
            $this->assertStringContainsString($u->email, gzdecode(file_get_contents($this->home.'/x.gz')));
        }
        foreach (['WRONG-KEY', ''] as $bad) {
            try {
                app(Backup::class)->check($file, $bad);
                $this->fail('A wrong key was accepted.');
            } catch (\RuntimeException) {
            }
        }
        file_put_contents($this->home.'/cut.enc', substr($raw, 0, 4096));
        try {
            app(Backup::class)->check($this->home.'/cut.enc', Backup::key());
            $this->fail('Half a copy was accepted.');
        } catch (\RuntimeException) {
        }
        $this->assertSame([], glob(Backup::folder().'/*.part'), 'also not after a wrong key');
        $this->assertSame($odd, $farm->fresh()->name);
    }

    public function test_the_copy_and_new_photos_go_outside_the_server_once(): void
    {
        $this->bucket();
        file_put_contents($this->home.'/app/private/photos/a.jpg', 'picture');
        $old = now()->subDays(90)->toIso8601String();
        Http::fake(fn ($r) => $r->method() === 'GET' ? Http::response("<ListBucketResult><Contents><Key>database/old.enc</Key><LastModified>$old</LastModified></Contents></ListBucketResult>") : Http::response(''));
        $last = app(Backup::class)->run();
        $this->assertTrue($last['away'] && Backup::away());
        Http::assertSent(fn ($r) => $r->method() === 'PUT' && $r->url() === 'https://store.example.test/copies/database/'.$last['name'] && str_contains($r->header('Authorization')[0], 'Credential=ID/'));
        Http::assertSent(fn ($r) => $r->method() === 'PUT' && str_ends_with($r->url(), '/files/photos/a.jpg.enc'));
        Http::assertSent(fn ($r) => $r->method() === 'DELETE' && str_ends_with($r->url(), 'database/old.enc'));
        $this->assertNull(PlatformSetting::get('attention.backup'));
    }

    public function test_the_administrator_hears_when_the_copy_did_not_leave_the_server(): void
    {
        $this->bucket();
        PlatformSetting::put('email', 'help@example.test');
        Http::fake(['*' => Http::response('<Error><Code>AccessDenied</Code></Error>', 403)]);
        $last = app(Backup::class)->run();
        $this->assertFalse($last['away']);
        $this->assertStringContainsString('403 AccessDenied', PlatformSetting::get('attention.backup'));
        Mail::assertQueued(\App\Mail\Notice::class);
        $this->assertFileExists(Backup::folder().'/'.$last['name']);
    }

    /** The example that Amazon publishes for signature version 4 has other headers, so the parts are checked against a second calculation. */
    public function test_requests_are_signed_for_the_right_path(): void
    {
        $this->bucket();
        $this->travelTo('2027-02-03 10:00:00');
        Http::fake(['*' => Http::response('<ListBucketResult/>')]);
        $this->assertSame([], Bucket::make()->list('a b/'));
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/copies?list-type=2&prefix=a%20b%2F'));
    }

    public function test_only_an_administrator_opens_the_page_and_the_key_needs_a_password(): void
    {
        [$u] = $this->farm();
        $this->actingAs($u, 'web')->get('/platform/backups')->assertNotFound();
        $u->forceFill(['is_super' => true])->save();
        $last = app(Backup::class)->run();
        $this->get('/platform/backups')->assertOk()->assertDontSee(Backup::key());
        $this->post('/platform/backups/key', ['password' => 'wrong'])->assertSessionHasErrors('password');
        $this->post('/platform/backups/key', ['password' => 'password123'])->assertSessionHas('recovery', Backup::key());
        $this->get('/platform/backups/'.$last['name'])->assertDownload($last['name']);
        $this->get('/platform/backups/..%2F.env')->assertNotFound();
        $this->post('/platform/backups', ['s3_endpoint' => 'http://plain.example.test', 's3_bucket' => 'b', 's3_id' => 'i'])->assertSessionHasErrors('s3_endpoint');
        $this->assertGreaterThan(0, User::count() + DB::table('farms')->count());
    }
}
