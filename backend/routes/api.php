<?php

use App\Http\Controllers\Api\ApiController as A;
use App\Http\Controllers\CommunityController as Talk;
use App\Http\Controllers\GuideController as Guide;
use App\Http\Controllers\HelpController as Help;
use App\Http\Controllers\StartController as Start;
use App\Http\Controllers\StoreController as Shop;
use App\Http\Controllers\SupportController as Support;
use Illuminate\Support\Facades\Route;

Route::middleware('throttle:10,1')->group(function () {
    Route::post('login', [A::class, 'login']);
    Route::post('register', [A::class, 'register']);
    Route::post('login/code', [A::class, 'loginCode']);
    Route::post('login/check', [A::class, 'loginCheck']);
});
Route::post('ingest/{id}', [A::class, 'ingest'])->whereNumber('id')->middleware('throttle:600,1');

Route::middleware(['auth:sanctum', 'farm', 'throttle:240,1'])->group(function () {
    Route::post('logout', [A::class, 'logout']);
    Route::get('bootstrap', [A::class, 'bootstrap']);
    Route::post('journey', [Start::class, 'journey']);
    Route::post('welcome', [A::class, 'welcome']);
    Route::get('enterprises', [A::class, 'enterprises']);
    Route::post('cycles', [A::class, 'startCycle']);
    Route::get('help', [Help::class, 'topics']);
    Route::post('help/ask', [Help::class, 'ask'])->middleware('throttle:12,1');
    Route::get('support', [Support::class, 'index']);
    Route::post('support', [Support::class, 'open'])->middleware('throttle:10,1');
    Route::get('support/{id}', [Support::class, 'show'])->whereNumber('id');
    Route::post('support/{id}', [Support::class, 'reply'])->whereNumber('id')->middleware('throttle:20,1');
    Route::get('support/{id}/photo/{message}', [Support::class, 'photo'])->whereNumber(['id', 'message']);
    Route::get('store', [Shop::class, 'index']);
    Route::match(['get', 'post'], 'store/cart', [Shop::class, 'cart']);
    Route::get('store/orders', [Shop::class, 'orders']);
    Route::post('store/orders', [Shop::class, 'checkout'])->middleware('throttle:10,1');
    Route::get('animals/{code}', [A::class, 'animal']);
    Route::get('tools', [A::class, 'tools']);
    Route::post('tools/{key}', [A::class, 'runTool']);
    Route::get('feeding/{type}', [Guide::class, 'apiFeeding']);
    Route::post('feeding/{type}', [Guide::class, 'saveFeeding'])->middleware('area:production');
    Route::get('communities', [Talk::class, 'index']);
    Route::get('communities/{slug}', [Talk::class, 'show']);
    Route::post('communities/{slug}/join', [Talk::class, 'join']);
    Route::post('communities/{slug}', [Talk::class, 'post'])->middleware('throttle:15,10');
    Route::get('posts/{id}', [Talk::class, 'read'])->whereNumber('id');
    Route::post('posts/{id}/comment', [Talk::class, 'comment'])->whereNumber('id')->middleware('throttle:30,10');
    Route::post('posts/{id}/helpful', [Talk::class, 'helpful'])->whereNumber('id');
    Route::post('{target}/{id}/report', [Talk::class, 'report'])->whereIn('target', ['post', 'comment'])->whereNumber('id')->middleware('throttle:20,60');
    Route::post('{target}/{id}/delete', [Talk::class, 'moderate'])->whereIn('target', ['post', 'comment'])->whereNumber('id')->defaults('action', 'delete');
    Route::post('block/{id}', [Talk::class, 'block'])->whereNumber('id');
    Route::post('sync', [A::class, 'sync']);
    Route::post('devices', [A::class, 'addDevice']);
    Route::get('scans', [A::class, 'scans']);
    Route::get('scans/{id}', [A::class, 'scanResult'])->whereNumber('id');
    Route::post('scans', [A::class, 'scan'])->middleware('throttle:12,1');
    Route::post('ask', [A::class, 'ask'])->middleware('throttle:12,1');
});
