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
