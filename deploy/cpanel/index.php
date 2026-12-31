<?php

use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

// The app itself is outside the public folder: /home/<account>/agriwyze-app
$home = dirname(__DIR__, 2).'/agriwyze-app';

// While the app is being set up or updated.
if (is_file($home.'/setup-needed')) {
    http_response_code(503);
    header('Retry-After: 60');
    header('Cache-Control: no-store');
    exit('<!doctype html><meta name="viewport" content="width=device-width"><title>Agriwyze</title><body style="font:18px system-ui;display:grid;place-items:center;min-height:90vh;color:#0e1a14"><p>Agriwyze is being updated. Please try again in a few minutes.</p>');
}
if (is_file($maintenance = $home.'/storage/framework/maintenance.php')) {
    require $maintenance;
}
require $home.'/vendor/autoload.php';
$app = require_once $home.'/bootstrap/app.php';
$app->usePublicPath(__DIR__);
$app->handleRequest(Request::capture());
