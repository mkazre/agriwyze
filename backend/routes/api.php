<?php

use App\Http\Controllers\Api\ApiController as A;
use Illuminate\Support\Facades\Route;

Route::middleware('throttle:10,1')->group(function () {
    Route::post('login', [A::class, 'login']);
    Route::post('register', [A::class, 'register']);
});
Route::post('ingest/{id}', [A::class, 'ingest'])->whereNumber('id')->middleware('throttle:600,1');

Route::middleware(['auth:sanctum', 'farm', 'throttle:240,1'])->group(function () {
    Route::post('logout', [A::class, 'logout']);
    Route::get('bootstrap', [A::class, 'bootstrap']);
    Route::get('animals/{code}', [A::class, 'animal']);
    Route::get('tools', [A::class, 'tools']);
    Route::post('tools/{key}', [A::class, 'runTool']);
    Route::post('sync', [A::class, 'sync']);
    Route::post('devices', [A::class, 'addDevice']);
    Route::get('scans', [A::class, 'scans']);
    Route::get('scans/{id}', [A::class, 'scanResult'])->whereNumber('id');
    Route::post('scans', [A::class, 'scan'])->middleware('throttle:12,1');
    Route::post('ask', [A::class, 'ask'])->middleware('throttle:12,1');
});
