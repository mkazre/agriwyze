<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(\App\Support\CurrentFarm::class);
        $this->app->scoped(\App\Support\Access::class);
        $this->app->scoped(\App\Services\Weather\Weather::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->app->resolving('mail.manager', fn () => \App\Support\Postman::apply());
        // "artisan serve" hides most settings from the site. This one tells PHP where its trusted certificates are.
        \Illuminate\Foundation\Console\ServeCommand::$passthroughVariables[] = 'PHP_INI_SCAN_DIR';
    }
}
