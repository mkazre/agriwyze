<?php

/*
 * For hosting without a terminal: one cron job, every minute, runs everything.
 * 1. Sets up or updates the app when the file "setup-needed" is there. The result is in storage/logs/setup.txt.
 * 2. Starts what is due: weather, renewals, reminders.
 * 3. Works through waiting jobs, such as Doctor scans. Only one worker at a time.
 */

use Illuminate\Contracts\Console\Kernel;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
chdir(__DIR__);
require __DIR__.'/vendor/autoload.php';
$app = require __DIR__.'/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$lock = function (string $name) {
    $file = fopen(__DIR__."/storage/framework/$name.lock", 'c');

    return $file && flock($file, LOCK_EX | LOCK_NB) ? $file : null;
};

$needed = __DIR__.'/setup-needed';
if (is_file($needed)) {
    if (! $busy = $lock('setup')) {
        exit;
    }
    try {
        $failed = $kernel->call('agriwyze:setup') !== 0;
        $said = $kernel->output();
    } catch (Throwable $e) {
        $failed = true;
        $said = $e->getMessage();
    }
    file_put_contents(__DIR__.'/storage/logs/setup.txt', date('Y-m-d H:i:s').' UTC  '.($failed ? 'NOT READY YET. It tries again every minute.' : 'READY')."\n\n".trim($said)."\n");
    if ($failed) {
        exit(1);
    }
    unlink($needed);
}

$kernel->call('schedule:run');
if ($worker = $lock('worker')) {
    $kernel->call('queue:work', ['--stop-when-empty' => true, '--max-time' => 50, '--timeout' => 600, '--tries' => 1]);
}
