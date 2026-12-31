<?php

use App\Http\Controllers\Api\ApiController as A;
use App\Http\Controllers\BuilderController as Build;
use App\Http\Controllers\CommunityController as Talk;
use App\Http\Controllers\FarmsController as Farms;
use App\Http\Controllers\HealthController as Health;
use App\Http\Controllers\InsightController as Insight;
use App\Http\Controllers\PlaceController as Pin;
use App\Http\Controllers\LandController as Land;
use App\Http\Controllers\WeatherController as Sky;
use App\Http\Controllers\GuideController as Guide;
use App\Http\Controllers\HelpController as Help;
use App\Http\Controllers\StartController as Start;
use App\Http\Controllers\StoreController as Shop;
use App\Http\Controllers\SupportController as Support;
use App\Http\Controllers\Api\PageController as Page;
use Illuminate\Support\Facades\Route;

Route::middleware('throttle:10,1')->group(function () {
    Route::post('login', [A::class, 'login']);
    Route::post('register', [A::class, 'register']);
    Route::post('register/buyer', [A::class, 'registerBuyer']);
    Route::post('login/code', [A::class, 'loginCode']);
    Route::post('login/check', [A::class, 'loginCheck']);
});
Route::post('ingest/{id}', [A::class, 'ingest'])->whereNumber('id')->middleware('throttle:600,1');

// Every page of the website, for the phone. The farm, role and package are checked by the page's own route.
Route::middleware(['auth:sanctum', 'throttle:240,1'])->group(function () {
    Route::get('me', [A::class, 'me']);
    Route::get('bells', [\App\Http\Controllers\BellController::class, 'count']);
    Route::post('push/devices', [\App\Http\Controllers\BellController::class, 'add']);
    Route::delete('push/devices', [\App\Http\Controllers\BellController::class, 'remove']);
    Route::get('menu', [Page::class, 'menu']);
    Route::get('page', [Page::class, 'show']);
    Route::post('page', [Page::class, 'send']);
    Route::get('page/file', [Page::class, 'file']);
    Route::get('page/paper', [Page::class, 'paper']);
    Route::post('logout', [A::class, 'logout']);
});

Route::middleware(['auth:sanctum', 'farm', 'throttle:240,1'])->group(function () {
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
    Route::post('scans/{id}/treat', [Health::class, 'treat'])->whereNumber('id')->middleware('area:production');
    Route::get('health', [Health::class, 'index'])->middleware('area:production');
    Route::post('health/{id}', [Health::class, 'answer'])->whereNumber('id')->middleware('area:production');
    Route::get('weather', [Sky::class, 'index']);
    Route::get('live/{part}', [Land::class, 'show'])->whereIn('part', ['soil', 'satellite', 'fires', 'prices', 'rates']);
    Route::post('land/pin', [Land::class, 'pin'])->middleware(['area:production', 'throttle:30,1']);
    Route::get('farms', [Farms::class, 'index']);
    Route::post('farms', [Farms::class, 'store'])->middleware('throttle:10,1');
    Route::get('place', [Pin::class, 'show']);
    Route::post('place', [Pin::class, 'save']);
    Route::get('place/find', [Pin::class, 'find'])->middleware('throttle:20,1');
    Route::get('insights', [Insight::class, 'index']);
    Route::post('insights', [Insight::class, 'write'])->middleware('throttle:6,1');
    Route::get('builder', [Build::class, 'index']);
    Route::get('builder/{type}', [Build::class, 'show']);
    Route::post('builder/{type}', [Build::class, 'save'])->middleware('throttle:20,1');
    Route::get('information', [A::class, 'information']);
    Route::post('ask', [A::class, 'ask'])->middleware('throttle:12,1');
});
