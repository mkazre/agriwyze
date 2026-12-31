<?php

use App\Http\Controllers\AuthController;
use App\Models\User;
use App\Services\Billing;
use App\Services\Books;
use App\Services\Store;
use App\Support\Hq;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('agriwyze:daily', function (Billing $billing, Books $books, Store $store) {
    // Each job runs even if another one fails.
    foreach (['subscriptions' => fn () => $billing->daily(), 'repeating invoices' => fn () => $books->repeatAll(), 'unpaid orders' => fn () => $store->lapse(), 'treatment programmes' => fn () => app(\App\Services\Programme::class)->readyAll()] as $name => $job) {
        try {
            $job();
            $this->info("Done: {$name}");
        } catch (Throwable $e) {
            report($e);
            $this->error("Failed: {$name}. See the log.");
        }
    }
})->purpose('Renewal reminders, income earned, repeating invoices and unpaid orders');

// Keeps the weather fresh and the jobs in line with it, also for people who only look at their phone. Calls are spread out.
Artisan::command('agriwyze:weather', function () {
    $keys = \App\Models\Farm::whereNotNull('weather_key')->distinct()->pluck('weather_key');
    foreach ($keys as $i => $key) {
        \App\Models\WeatherPoint::firstOrCreate(['key' => $key]);
        \App\Jobs\FetchWeather::dispatch($key)->delay(now()->addSeconds($i % 1200));
    }
    \App\Services\Weather\Weather::forgetOld();
    $this->info($keys->count().' places');
})->purpose('Asks for new forecasts');

// Soil, pictures, fires, prices and rates, each when it is time.
Artisan::command('agriwyze:live', fn (\App\Services\Live\Live $live) => $this->info($live->refresh().' things looked at'))->purpose('Asks for new open data about each farm\'s place');

// Each minute: the morning plans, reminders, evening checks and weekly reports that are due now, in each farm's own time.
Artisan::command('agriwyze:emails', function (\App\Services\Updates $updates) {
    if (! \App\Support\Postman::ready()) {
        return; // no mailbox yet, and nothing old is sent once there is one
    }
    $this->info($updates->due().' emails in line');
    if (now()->minute === 11) {
        \Illuminate\Support\Facades\DB::table('farm_mails')->where('created_at', '<', now()->subDays(45))->delete();
    }
})->purpose('Puts the farm emails that are due in line');

Artisan::command('agriwyze:backup', function (\App\Services\Backup $backup) {
    $r = $backup->run();
    $this->info("{$r['name']}: {$r['rows']} records".($r['away'] ? ', also outside the server.' : ', on this server only.')." {$r['note']}");
})->purpose('Makes a locked copy of the database, and sends it to storage outside the server');

// Gives 2 when nothing was touched, so that the site can simply open again.
Artisan::command('agriwyze:restore {name} {--key=}', function (string $name, \App\Services\Backup $backup) {
    try {
        $key = $this->option('key') ?: \App\Services\Backup::key();
        $file = \App\Services\Backup::folder().'/'.basename($name);
        if (! is_file($file)) {
            $bucket = \App\Support\Bucket::make() ?? throw new RuntimeException("The file {$name} is not in storage/app/backups.");
            $bucket->get('database/'.basename($name), $file);
        }
        $backup->check($file, $key);
        $safe = null;
        try {
            $own = \App\Services\Backup::key();
            $this->info('The present state was saved first: '.($safe = $backup->run()['name']));
        } catch (Throwable) {
            $this->warn('The present state could not be saved. Going on with the restore.');
        }
    } catch (Throwable $e) {
        $this->error($e->getMessage().' Nothing was changed.');

        return 2;
    }
    try {
        $steps = $backup->restore($file, $key);
    } catch (Throwable $e) {
        $this->error(\Illuminate\Support\Str::limit($e->getMessage(), 300));
        if (! $safe) {
            return 1;
        }
        $backup->restore(\App\Services\Backup::folder().'/'.$safe, $own);
        $this->error('The copy did not fit. Everything was put back as it was before.');

        return 2;
    }
    $this->info($steps.' steps put back from '.$name);
    try {
        if ($bucket = \App\Support\Bucket::make()) {
            $this->info($backup->photosBack($bucket, $key).' photos brought back');
        }
    } catch (Throwable $e) {
        $this->warn('Photos: '.$e->getMessage());
    }

    return 0;
})->purpose('Puts a copy of the database back');

Artisan::command('agriwyze:files', function () {
    try {
        [$sent, $cleared] = \App\Support\Shelf::move();
        \App\Models\PlatformSetting::where('key', 'attention.photos')->delete();
        $this->info("{$sent} sent, {$cleared} cleared here");
    } catch (Throwable $e) {
        report($e);
        \App\Models\PlatformSetting::put('attention.photos', 'Photos are waiting on this server. '.\Illuminate\Support\Str::limit($e->getMessage(), 200).' Check Settings, Connections.');
    }
})->purpose('Moves new photos to the photo storage');
Artisan::command('agriwyze:notify {--daily}', function (\App\Services\Notify $notify, \App\Services\Push $push) {
    $this->info(($this->option('daily') ? $notify->daily() : $notify->due()).' told');
    if (! $this->option('daily') && now()->minute % 15 === 0) {
        rescue(fn () => $push->receipts());
    }
})->purpose('Notifications that are due now');
Schedule::command('agriwyze:notify')->everyMinute()->withoutOverlapping(10);
Schedule::command('agriwyze:notify --daily')->dailyAt('07:10')->withoutOverlapping();
Artisan::command('agriwyze:nearby', fn (\App\Services\Nearby $n) => $this->info($n->run().' told'))->purpose('Warn farms when several around them report the same disease');
Schedule::command('agriwyze:nearby')->cron('23 5,9,13,17 * * *')->withoutOverlapping();
Artisan::command('agriwyze:market', fn (\App\Services\Market $market) => $this->info($market->daily().' orders closed'))->purpose('Close market orders nobody answered');
Schedule::command('agriwyze:market')->dailyAt('06:20')->withoutOverlapping();
Schedule::command('agriwyze:files')->everyFiveMinutes()->withoutOverlapping(15);
Schedule::command('agriwyze:emails')->everyMinute()->withoutOverlapping(10);
Schedule::command('agriwyze:backup')->dailyAt('00:20')->withoutOverlapping(180);
Schedule::command('agriwyze:live')->cron('41 */3 * * *')->withoutOverlapping();
Schedule::command('agriwyze:weather')->cron('17 */3 * * *')->withoutOverlapping();
Schedule::command('agriwyze:daily')->dailyAt('04:30')->withoutOverlapping();

Artisan::command('agriwyze:admin {email}', function (string $email) {
    $user = AuthController::find($email);
    if (! $user) {
        $password = (string) $this->secret('New password (at least 12 characters)');
        if (strlen($password) < 12) {
            $this->error('Too short. Nothing was changed.');

            return 1;
        }
        $user = User::create(['name' => $this->ask('Name') ?: 'Administrator', 'email' => strtolower($email), 'password' => $password]);
    }
    $user->forceFill(['is_super' => true, 'level' => 3])->save();
    Hq::farm()->users()->syncWithoutDetaching([$user->id => ['role' => 'owner']]);
    $this->info("{$user->email} is now a super admin.");

    return 0;
})->purpose('Make someone a super admin');

// For hosting without a terminal: cron.php runs this once after each upload. Running it again does no harm.
Artisan::command('agriwyze:setup', function () {
    if (! config('app.key')) {
        $this->call('key:generate', ['--force' => true]);
    }
    foreach (['storage/logs', 'storage/framework/views', 'storage/framework/cache', 'storage/app/private', 'bootstrap/cache'] as $dir) {
        if (! is_writable(base_path($dir))) {
            $this->error("This folder cannot be written to: {$dir}");

            return 1;
        }
    }
    try {
        \Illuminate\Support\Facades\DB::connection()->getPdo();
    } catch (Throwable $e) {
        // The full message can hold the user name and the host, so only the reason is shown.
        $this->error('The database did not open. Check DB_DATABASE, DB_USERNAME and DB_PASSWORD in the .env file. Code: '.$e->getCode());

        return 1;
    }
    if ($this->call('migrate', ['--force' => true]) !== 0) {
        return 1;
    }
    $this->call('view:clear');
    $this->call('route:cache');
    $this->call('view:cache');

    // The first super admin comes from the .env file. Once there is one, these two lines do nothing.
    if (! User::where('is_super', true)->exists()) {
        [$email, $password] = [strtolower(trim((string) config('farm.admin.email'))), (string) config('farm.admin.password')];
        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 12) {
            $this->error('Fill in ADMIN_EMAIL and ADMIN_PASSWORD (at least 12 characters) in the .env file.');

            return 1;
        }
        if (AuthController::find($email)) {
            $this->error('ADMIN_EMAIL already has an account. Use an address that has none.');

            return 1;
        }
        $user = User::create(['name' => 'Administrator', 'email' => $email, 'password' => $password]);
        $user->forceFill(['is_super' => true, 'level' => 3])->save();
        Hq::farm()->users()->syncWithoutDetaching([$user->id => ['role' => 'owner']]);
        $this->info('Super admin made. Now empty ADMIN_PASSWORD in the .env file.');
    }
    $this->info('Agriwyze is ready.');

    return 0;
})->purpose('Sets up or updates the app after an upload');
