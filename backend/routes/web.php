<?php

use App\Http\Controllers\AdminController as Admin;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BillingController as Billing;
use App\Http\Controllers\BuilderController as Build;
use App\Http\Controllers\EmailsController as Emails;
use App\Http\Controllers\HealthController as Health;
use App\Http\Controllers\InsightController as Insight;
use App\Http\Controllers\HelpController as Help;
use App\Http\Controllers\PlatformController as Hq;
use App\Http\Controllers\StartController as Start;
use App\Http\Controllers\StoreController as Shop;
use App\Http\Controllers\SupportController as Support;
use App\Http\Controllers\CommunityController as Talk;
use App\Http\Controllers\FarmsController as Farms;
use App\Http\Controllers\FinanceController as Finance;
use App\Http\Controllers\GuideController as Guide;
use App\Http\Controllers\ModuleController as Module;
use App\Http\Controllers\PlaceController as Pin;
use App\Http\Controllers\SiteController as Site;
use App\Http\Controllers\LandController as Land;
use App\Http\Controllers\WeatherController as Sky;
use Illuminate\Support\Facades\Route;

Route::get('/', [Site::class, 'home']);
Route::get('packages', [Site::class, 'packages']);
Route::get('store', [Shop::class, 'window']);
Route::get('store/photo/{id}', [Shop::class, 'photo'])->whereNumber('id');
Route::get('pay/{reference}', [Billing::class, 'pay'])->middleware('signed:relative')->name('pay');
Route::post('pay/{reference}', [Billing::class, 'start'])->where('reference', 'AW-.+')->middleware(['signed:relative', 'throttle:20,1']);
Route::post('pay/paynow', [Billing::class, 'paynow'])->middleware('throttle:120,1');
Route::get('enter', [AuthController::class, 'arrive'])->middleware('throttle:30,1');
Route::get('features', [Site::class, 'features']);
Route::get('information', [Site::class, 'information']);
Route::get('map', [Site::class, 'map'])->middleware('throttle:60,1');
// The tools themselves open only after signing in. These pages explain them. Old deep links lead inside for members.
foreach (['feeding', 'seasons', 'builder', 'calculators'] as $what) {
    Route::get($what, [Site::class, 'inside'])->defaults('what', $what);
}
Route::get('feeding/{one}', [Site::class, 'within'])->defaults('what', 'feeding');
Route::get('seasons/{one}', [Site::class, 'within'])->defaults('what', 'seasons');
Route::get('builder/{one}', [Site::class, 'within'])->defaults('what', 'builder');
Route::get('tools/{one?}', [Site::class, 'within'])->defaults('what', 'calculators');
Route::get('contact', [Site::class, 'contact']);
Route::post('contact', [Site::class, 'write'])->middleware('throttle:5,1');
Route::get('community/photo/{post}/{n}', [Talk::class, 'photo'])->whereNumber(['post', 'n'])->middleware('signed:relative')->name('community.photo');
Route::get('p/{code}', [Site::class, 'passport'])->middleware('throttle:60,1');

Route::match(['get', 'post'], 'emails/stop/{farm}/{user}/{kind}', [Emails::class, 'stop'])->whereNumber(['farm', 'user'])->middleware(['signed:relative', 'throttle:30,1'])->name('email.stop');
Route::get('go/{farm}', [Emails::class, 'go'])->whereNumber('farm')->middleware('auth');

Route::middleware('guest')->group(function () {
    Route::get('login', [AuthController::class, 'form'])->name('login');
    Route::get('register', [AuthController::class, 'joinForm']);
    Route::post('login/code', [AuthController::class, 'code'])->middleware('throttle:8,1');
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:10,1');
    Route::post('register', [AuthController::class, 'register'])->middleware('throttle:10,1');
});
Route::post('logout', [AuthController::class, 'logout'])->middleware('auth');
Route::match(['get', 'post'], 'choose', [AuthController::class, 'choose'])->middleware('auth');

Route::prefix('platform')->middleware(['auth', 'super'])->group(function () {
    Route::get('/', [Hq::class, 'home']);
    Route::get('start', [Hq::class, 'start']);
    Route::post('tour-done', [Hq::class, 'tourDone']);
    Route::post('attention/{key}', [Hq::class, 'dismiss']);
    Route::get('books', [Hq::class, 'books']);
    Route::get('packages', [Hq::class, 'packages']);
    Route::get('packages/new', [Hq::class, 'package']);
    Route::get('packages/{id}', [Hq::class, 'package'])->whereNumber('id');
    Route::post('packages/{id?}', [Hq::class, 'savePackage'])->whereNumber('id');
    Route::delete('packages/{id}', [Hq::class, 'deletePackage'])->whereNumber('id');
    Route::get('customers', [Hq::class, 'customers']);
    Route::get('customers/{id}', [Hq::class, 'customer'])->whereNumber('id');
    Route::post('customers/{id}/{what}', [Hq::class, 'saveCustomer'])->whereNumber('id')->whereIn('what', ['plan', 'address', 'pause', 'exceptions']);
    Route::get('payments', [Hq::class, 'payments']);
    Route::post('payments/recognise', [Hq::class, 'recognise']);
    Route::post('payments/{id}/{action}', [Hq::class, 'payment'])->whereNumber('id')->whereIn('action', ['approve', 'refuse']);
    Route::get('suppliers', [Hq::class, 'suppliers']);
    Route::get('suppliers/new', [Hq::class, 'supplier']);
    Route::get('suppliers/{id}', [Hq::class, 'supplier'])->whereNumber('id');
    Route::post('suppliers/{id?}', [Hq::class, 'saveSupplier'])->whereNumber('id');
    Route::post('suppliers/{id}/{action}', [Hq::class, 'supplierAction'])->whereNumber('id')->whereIn('action', ['fee', 'payout']);
    Route::get('products', [Hq::class, 'products']);
    Route::get('products/new', [Hq::class, 'product']);
    Route::get('products/{id}', [Hq::class, 'product'])->whereNumber('id');
    Route::post('products/{id?}', [Hq::class, 'saveProduct'])->whereNumber('id');
    Route::post('products/{id}/stock', [Hq::class, 'restock'])->whereNumber('id');
    Route::get('orders', [Hq::class, 'orders']);
    Route::get('orders/{id}', [Hq::class, 'order'])->whereNumber('id');
    Route::get('orders/{id}/prescription', [Hq::class, 'prescription'])->whereNumber('id');
    Route::post('orders/{id}/{action}', [Hq::class, 'orderAction'])->whereNumber('id')->whereIn('action', ['packed', 'shipped', 'delivered', 'cancelled', 'approve', 'refuse']);
    Route::get('messages', [Hq::class, 'messages']);
    Route::post('messages/{id}', [Hq::class, 'messageDone'])->whereNumber('id');
    Route::get('tickets', [Support::class, 'inbox']);
    Route::get('tickets/{id}', [Support::class, 'read'])->whereNumber('id');
    Route::post('tickets/{id}', [Support::class, 'answer'])->whereNumber('id');
    Route::get('tickets/{id}/photo/{message}', [Support::class, 'staffPhoto'])->whereNumber(['id', 'message']);
    Route::get('builds', [Build::class, 'requests']);
    Route::get('builds/{id}', [Build::class, 'request'])->whereNumber('id');
    Route::post('builds/{id}', [Build::class, 'answer'])->whereNumber('id');
    Route::get('reports', [Hq::class, 'reports']);
    Route::post('reports/{target}/{id}/{action}', [Hq::class, 'moderate'])->whereIn('target', ['post', 'comment'])->whereNumber('id')->whereIn('action', ['hide', 'restore']);
    Route::get('settings', [Hq::class, 'settings']);
    Route::post('settings', [Hq::class, 'saveSettings']);
    Route::post('settings/admin', [Hq::class, 'admin']);
    Route::post('settings/mail', [Hq::class, 'saveMail']);
    Route::post('settings/mail/test', [Hq::class, 'testMail'])->middleware('throttle:10,1');
    Route::get('backups', [Hq::class, 'backups']);
    Route::post('backups', [Hq::class, 'saveBackups']);
    Route::post('backups/now', [Hq::class, 'backupNow'])->middleware('throttle:4,1');
    Route::post('backups/key', [Hq::class, 'backupKey'])->middleware('throttle:10,1');
    Route::get('backups/{name}', [Hq::class, 'backupFile'])->where('name', '[\w.-]+');
});

Route::prefix('admin')->middleware(['auth', 'farm'])->group(function () {
    Route::get('/', [Admin::class, 'dashboard']);
    Route::get('welcome', [Start::class, 'welcome']);
    Route::post('welcome', [Start::class, 'saveWelcome']);
    Route::get('start', [Start::class, 'index']);
    Route::post('journey', [Start::class, 'journey']);
    Route::post('help', [Help::class, 'show']);
    Route::post('help/ask', [Help::class, 'ask'])->middleware('throttle:12,1');
    Route::get('support', [Support::class, 'index']);
    Route::post('support', [Support::class, 'open'])->middleware('throttle:10,1');
    Route::get('support/{id}', [Support::class, 'show'])->whereNumber('id');
    Route::post('support/{id}', [Support::class, 'reply'])->whereNumber('id')->middleware('throttle:20,1');
    Route::get('support/{id}/photo/{message}', [Support::class, 'photo'])->whereNumber(['id', 'message']);
    Route::get('billing', [Billing::class, 'index']);
    Route::post('billing', [Billing::class, 'choose']);
    Route::post('billing/cancel', [Billing::class, 'cancel']);
    Route::prefix('store')->group(function () {
        Route::get('/', [Shop::class, 'index']);
        Route::get('p/{id}', [Shop::class, 'show'])->whereNumber('id');
        Route::match(['get', 'post'], 'cart', [Shop::class, 'cart']);
        Route::post('feeding', [Shop::class, 'feeding']);
        Route::post('checkout', [Shop::class, 'checkout'])->middleware('throttle:10,1');
        Route::get('orders', [Shop::class, 'orders']);
        Route::get('orders/{number}', [Shop::class, 'order']);
        Route::post('orders/{number}/{action}', [Shop::class, 'orderAction'])->whereIn('action', ['received', 'cancel']);
    });
    Route::get('enterprises', [Admin::class, 'enterprises']);
    Route::get('enterprises/{type}', [Admin::class, 'enterprise']);
    Route::post('cycles', [Admin::class, 'storeCycle']);
    Route::get('cycles/{id}', [Admin::class, 'cycle'])->whereNumber('id');
    Route::post('cycles/{id}', [Admin::class, 'updateCycle'])->whereNumber('id');
    Route::post('cycles/{id}/record', [Admin::class, 'record'])->whereNumber('id');
    Route::post('cycles/{id}/dip-plan', [Admin::class, 'dipPlan'])->whereNumber('id');
    Route::post('tasks/{id}/done', [Health::class, 'done'])->whereNumber('id')->middleware('area:production');
    Route::middleware('area:production')->group(function () {
        Route::get('health', [Health::class, 'index']);
        Route::post('health', [Health::class, 'add']);
        Route::get('health/{id}', [Health::class, 'show'])->whereNumber('id');
        Route::post('health/{id}', [Health::class, 'save'])->whereNumber('id');
    });
    Route::post('doctor/{id}/treat', [Health::class, 'treat'])->whereNumber('id')->middleware('area:production');
    Route::get('weather', [Sky::class, 'index']);
    foreach (['soil', 'satellite', 'fires', 'prices'] as $part) {
        Route::get($part, [Land::class, 'show'])->defaults('part', $part);
    }
    Route::get('rates', [Land::class, 'show'])->defaults('part', 'rates')->middleware('area:finance');
    Route::post('land/pin', [Land::class, 'pin'])->middleware(['area:production', 'throttle:30,1']);
    Route::get('insights', [Insight::class, 'index']);
    Route::post('insights', [Insight::class, 'write'])->middleware('throttle:6,1');
    Route::get('insights/{id}', [Insight::class, 'show'])->whereNumber('id');
    Route::post('insights/{id}/plan', [Insight::class, 'plan'])->whereNumber('id')->middleware('area:production');
    Route::get('builder', [Build::class, 'index']);
    Route::get('builder/{type}', [Build::class, 'show']);
    Route::post('builder/{type}', [Build::class, 'save'])->middleware('throttle:20,1');
    Route::get('designs/{id}', [Build::class, 'design'])->whereNumber('id');
    Route::post('designs/{id}', [Build::class, 'act'])->whereNumber('id')->middleware('throttle:20,1');
    Route::get('information', [Site::class, 'farmInformation']);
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

    Route::get('emails', [Emails::class, 'index']);
    Route::post('emails', [Emails::class, 'save']);
    Route::post('emails/sample', [Emails::class, 'sample'])->middleware('throttle:6,60');
    Route::get('settings', [Admin::class, 'settings']);
    Route::post('settings', [Admin::class, 'saveSettings']);
    Route::get('farms', [Farms::class, 'index']);
    Route::post('farms', [Farms::class, 'store'])->middleware('throttle:10,1');
    Route::post('farms/{id}/open', [Farms::class, 'open'])->whereNumber('id');
    Route::post('place', [Pin::class, 'save']);
    Route::get('place/find', [Pin::class, 'find'])->middleware('throttle:20,1');
    Route::post('settings/users', [Admin::class, 'addUser']);

    Route::prefix('finance')->middleware('area:finance')->group(function () {
        Route::get('/', [Finance::class, 'index']);
        Route::post('cash', [Finance::class, 'cash']);
        Route::get('invoices/{direction}', [Finance::class, 'invoices'])->whereIn('direction', ['sale', 'purchase']);
        Route::get('invoices/{direction}/new', [Finance::class, 'invoiceForm'])->whereIn('direction', ['sale', 'purchase']);
        Route::post('invoices/{direction}', [Finance::class, 'storeInvoice'])->whereIn('direction', ['sale', 'purchase']);
        Route::get('invoice/{id}', [Finance::class, 'invoice'])->whereNumber('id');
        Route::post('invoice/{id}/{action}', [Finance::class, 'invoiceAction'])->whereNumber('id')->whereIn('action', ['post', 'void', 'pay', 'delete']);
        Route::post('invoice/{id}/credit', [Finance::class, 'credit'])->whereNumber('id');
        Route::post('invoice/{id}/repeat', [Finance::class, 'repeat'])->whereNumber('id');
        Route::get('recurring', [Finance::class, 'recurring']);
        Route::post('recurring/{id}', [Finance::class, 'toggleRecurring'])->whereNumber('id');
        Route::match(['get', 'post'], 'bank', [Finance::class, 'bank']);
        Route::post('bank/{id}', [Finance::class, 'bankLine'])->whereNumber('id');
        Route::get('forecast', [Finance::class, 'forecast']);
        Route::get('journal', [Finance::class, 'journal']);
        Route::post('journal', [Finance::class, 'storeJournal']);
        Route::post('journal/{id}/reverse', [Finance::class, 'reverse'])->whereNumber('id');
        Route::get('reports/{name}', [Finance::class, 'report']);
        Route::match(['get', 'post'], 'reconcile', [Finance::class, 'reconcile']);
        Route::get('assets', [Finance::class, 'assets']);
        Route::post('assets/{action}', [Finance::class, 'assetAction'])->whereIn('action', ['buy', 'depreciate', 'wages', 'value']);
    });

    Route::get('m/{key}', [Module::class, 'index']);
    Route::post('m/{key}/suggested', [Module::class, 'suggested']);
    Route::get('m/{key}/export', [Module::class, 'export']);
    Route::get('m/{key}/new', [Module::class, 'form']);
    Route::get('m/{key}/{id}', [Module::class, 'form'])->whereNumber('id');
    Route::post('m/{key}/{id?}', [Module::class, 'save'])->whereNumber('id');
    Route::delete('m/{key}/{id}', [Module::class, 'destroy'])->whereNumber('id');
});
