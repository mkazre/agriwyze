<?php

/*
 * For hosting without a terminal: one cron job, every minute, runs everything.
 * 0. Puts a backup back when the file "restore-needed" is there (see Backups in the super admin panel).
 * 1. Sets up or updates the app when the file "setup-needed" is there. The result is in storage/logs/setup.txt.
 * 2. Starts what is due: weather, renewals, reminders.
 * 3. Works through waiting jobs: first emails, weather and the like, then Doctor scans. A scan takes minutes, but the
 *    next minute's run finds the first line free, so nothing waits behind it. Two scans can run side by side.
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
$back = __DIR__.'/restore-needed';
if (is_file($back)) {
    if (! $busy = $lock('setup')) {
        exit;
    }
    [$name, $key] = array_pad(array_map('trim', file($back)), 2, '');
    rename($back, $back.'-started'); // never twice by itself
    $open = ! is_file($needed);
    touch($needed); // the site shows "being updated" from here
    try {
        $code = $kernel->call('agriwyze:restore', ['name' => $name] + ($key ? ['--key' => $key] : []));
        $said = $kernel->output();
    } catch (Throwable $e) {
        $code = 1;
        $said = 'The restore stopped halfway: '.$e->getMessage().' Try again with another copy.';
    }
    file_put_contents(__DIR__.'/storage/logs/setup.txt', $restored = date('Y-m-d H:i:s T').'  RESTORE '.([0 => 'DONE', 2 => 'NOT DONE'][$code] ?? 'FAILED')."\n\n".trim($said)."\n\n");
    unlink($back.'-started');
    if ($code === 2 && $open) {
        unlink($needed);
    } elseif ($code === 1) {
        exit(1);
    }
    flock($busy, LOCK_UN);
}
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
    file_put_contents(__DIR__.'/storage/logs/setup.txt', ($restored ?? '').date('Y-m-d H:i:s T').'  '.($failed ? 'NOT READY YET. It tries again every minute.' : 'READY')."\n\n".trim($said)."\n");
    if ($failed) {
        exit(1);
    }
    unlink($needed);
}

$kernel->call('schedule:run');
$work = fn (string $line) => $kernel->call('queue:work', ['--queue' => $line, '--stop-when-empty' => true, '--max-time' => 50, '--timeout' => 600, '--tries' => 1]);
if ($worker = $lock('worker')) {
    $work('default,mail');
    flock($worker, LOCK_UN);
}
if ($worker = $lock('doctor-1') ?? $lock('doctor-2')) {
    $work('doctor');
}
