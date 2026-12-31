<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias(['throttle' => \App\Http\Middleware\Throttle::class, 'farm' => \App\Http\Middleware\ResolveFarm::class, 'area' => \App\Http\Middleware\AllowArea::class, 'super' => \App\Http\Middleware\SuperAdmin::class]);
        $middleware->web(append: [\App\Http\Middleware\KnownHost::class]);
        // The address is checked before anyone is asked to sign in.
        $middleware->prependToPriorityList(before: \Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests::class, prepend: \App\Http\Middleware\KnownHost::class);
        $middleware->validateCsrfTokens(except: ['pay/paynow', 'emails/stop/*', 'hooks/whatsapp']);
        // Only our own domain and customers' addresses under it are answered.
        $middleware->trustHosts(at: fn () => ['^(.+\.)?'.preg_quote((string) config('farm.domain')).'$'], subdomains: false);
        $middleware->redirectGuestsTo('/login');
        $middleware->redirectUsersTo(fn ($r) => $r->user()?->is_super && \App\Support\Instance::isCentral($r) ? '/platform' : '/admin');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn ($request) => $request->is('api/*') || $request->expectsJson());
    })->create();
