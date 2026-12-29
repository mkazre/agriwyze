<?php

use App\Http\Controllers\AdminController as Admin;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CommunityController as Talk;
use App\Http\Controllers\FinanceController as Finance;
use App\Http\Controllers\GuideController as Guide;
use App\Http\Controllers\ModuleController as Module;
use App\Http\Controllers\SiteController as Site;
use Illuminate\Support\Facades\Route;

Route::get('/', [Site::class, 'home']);
Route::get('features', [Site::class, 'features']);
Route::get('tools/{key}', [Site::class, 'tool']);
Route::get('feeding/{type?}', [Guide::class, 'publicFeeding']);
Route::get('seasons/{month?}', [Guide::class, 'publicSeason'])->whereNumber('month');
Route::get('community/photo/{post}/{n}', [Talk::class, 'photo'])->whereNumber(['post', 'n'])->middleware('signed:relative')->name('community.photo');
Route::get('p/{code}', [Site::class, 'passport'])->middleware('throttle:60,1');
Route::post('join', [Site::class, 'lead'])->middleware('throttle:5,1');

Route::middleware('guest')->group(function () {
    Route::view('login', 'auth.login')->name('login');
    Route::view('register', 'auth.register');
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:10,1');
    Route::post('register', [AuthController::class, 'register'])->middleware('throttle:10,1');
});
Route::post('logout', [AuthController::class, 'logout'])->middleware('auth');

Route::prefix('admin')->middleware(['auth', 'farm'])->group(function () {
    Route::get('/', [Admin::class, 'dashboard']);
    Route::get('enterprises', [Admin::class, 'enterprises']);
    Route::get('enterprises/{type}', [Admin::class, 'enterprise']);
    Route::post('cycles', [Admin::class, 'storeCycle']);
    Route::get('cycles/{id}', [Admin::class, 'cycle'])->whereNumber('id');
    Route::post('cycles/{id}', [Admin::class, 'updateCycle'])->whereNumber('id');
    Route::post('cycles/{id}/record', [Admin::class, 'record'])->whereNumber('id');
    Route::post('cycles/{id}/dip-plan', [Admin::class, 'dipPlan'])->whereNumber('id');
    Route::post('tasks/{id}/done', [Admin::class, 'completeTask'])->whereNumber('id')->middleware('area:production');
    Route::post('alerts/{id}/resolve', [Admin::class, 'resolveAlert'])->whereNumber('id');

    Route::get('feeding/{type?}', [Guide::class, 'feeding']);
    Route::post('feeding/{type}', [Guide::class, 'saveFeeding'])->middleware('area:production');
    Route::get('season/{month?}', [Guide::class, 'season'])->whereNumber('month');
    Route::post('season/{month}', [Guide::class, 'addSeasonTasks'])->whereNumber('month')->middleware('area:production');
    Route::post('reminders/{id}/done', [Guide::class, 'tick'])->whereNumber('id')->middleware('area:production');

    Route::prefix('community')->group(function () {
        Route::get('/', [Talk::class, 'index']);
        Route::post('/', [Talk::class, 'create'])->middleware('throttle:6,60');
        Route::post('name', [Talk::class, 'name']);
        Route::get('c/{slug}', [Talk::class, 'show']);
        Route::post('c/{slug}/join', [Talk::class, 'join']);
        Route::post('c/{slug}', [Talk::class, 'post'])->middleware('throttle:15,10');
        Route::get('post/{id}', [Talk::class, 'read'])->whereNumber('id');
        Route::post('post/{id}/comment', [Talk::class, 'comment'])->whereNumber('id')->middleware('throttle:30,10');
        Route::post('post/{id}/helpful', [Talk::class, 'helpful'])->whereNumber('id');
        Route::post('{target}/{id}/report', [Talk::class, 'report'])->whereIn('target', ['post', 'comment'])->whereNumber('id')->middleware('throttle:20,60');
        Route::post('{target}/{id}/{action}', [Talk::class, 'moderate'])->whereIn('target', ['post', 'comment'])->whereNumber('id')->whereIn('action', ['hide', 'restore', 'ban', 'delete']);
        Route::post('block/{id}', [Talk::class, 'block'])->whereNumber('id');
    });

    Route::get('doctor', [Admin::class, 'doctor']);
    Route::post('doctor', [Admin::class, 'scan'])->middleware('throttle:12,1');
    Route::get('doctor/{id}', [Admin::class, 'diagnosis'])->whereNumber('id');
    Route::get('doctor/{id}/photo/{n}', [Admin::class, 'scanPhoto'])->whereNumber(['id', 'n'])->middleware('area:doctor');
    Route::post('doctor/{id}/review', [Admin::class, 'reviewScan'])->whereNumber('id');
    Route::post('doctor/{id}/retry', [Admin::class, 'retryScan'])->whereNumber('id')->middleware('throttle:12,1');

    Route::get('advisor', [Admin::class, 'advisor']);
    Route::post('advisor', [Admin::class, 'ask'])->middleware('throttle:12,1');
    Route::post('advisor/plan', [Admin::class, 'plan'])->middleware('throttle:12,1');

    Route::get('stock', [Admin::class, 'stock']);
    Route::post('stock', [Admin::class, 'moveStock']);
    Route::get('recipes/{id}', [Admin::class, 'recipe'])->whereNumber('id');
    Route::post('recipes/{id}/ingredients', [Admin::class, 'saveIngredients'])->whereNumber('id');
    Route::post('recipes/{id}/produce', [Admin::class, 'produce'])->whereNumber('id');
    Route::match(['get', 'post'], 'ration', [Admin::class, 'ration']);
    Route::get('tools/{key?}', [Admin::class, 'tools']);

    Route::get('devices', [Admin::class, 'devices']);
    Route::post('devices', [Admin::class, 'storeDevice']);
    Route::get('devices/{id}', [Admin::class, 'device'])->whereNumber('id');

    Route::get('settings', [Admin::class, 'settings']);
    Route::post('settings', [Admin::class, 'saveSettings']);
    Route::post('settings/users', [Admin::class, 'addUser']);

    Route::prefix('finance')->middleware('area:finance')->group(function () {
        Route::get('/', [Finance::class, 'index']);
        Route::post('cash', [Finance::class, 'cash']);
        Route::get('invoices/{direction}', [Finance::class, 'invoices'])->whereIn('direction', ['sale', 'purchase']);
        Route::get('invoices/{direction}/new', [Finance::class, 'invoiceForm'])->whereIn('direction', ['sale', 'purchase']);
        Route::post('invoices/{direction}', [Finance::class, 'storeInvoice'])->whereIn('direction', ['sale', 'purchase']);
        Route::get('invoice/{id}', [Finance::class, 'invoice'])->whereNumber('id');
        Route::post('invoice/{id}/{action}', [Finance::class, 'invoiceAction'])->whereNumber('id')->whereIn('action', ['post', 'void', 'pay', 'delete']);
        Route::get('journal', [Finance::class, 'journal']);
        Route::post('journal', [Finance::class, 'storeJournal']);
        Route::post('journal/{id}/reverse', [Finance::class, 'reverse'])->whereNumber('id');
        Route::get('reports/{name}', [Finance::class, 'report']);
        Route::match(['get', 'post'], 'reconcile', [Finance::class, 'reconcile']);
        Route::get('assets', [Finance::class, 'assets']);
        Route::post('assets/{action}', [Finance::class, 'assetAction'])->whereIn('action', ['buy', 'depreciate', 'wages', 'value']);
    });

    Route::get('m/{key}', [Module::class, 'index']);
    Route::get('m/{key}/export', [Module::class, 'export']);
    Route::get('m/{key}/new', [Module::class, 'form']);
    Route::get('m/{key}/{id}', [Module::class, 'form'])->whereNumber('id');
    Route::post('m/{key}/{id?}', [Module::class, 'save'])->whereNumber('id');
    Route::delete('m/{key}/{id}', [Module::class, 'destroy'])->whereNumber('id');
});
