<?php

namespace Concept24\NovaAiReport;

use Concept24\NovaAiReport\Http\Middleware\Authorize;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Laravel\Nova\Nova;

class NovaAiReportServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/nova-ai-report.php', 'nova-ai-report');
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__.'/../config/nova-ai-report.php' => config_path('nova-ai-report.php'),
        ], 'nova-ai-report-config');

        $this->app->booted(function () {
            $this->registerInertiaRoute();
            $this->registerApiRoutes();
        });
    }

    protected function registerInertiaRoute(): void
    {
        Nova::router()->group(function ($router) {
            $router->get('/nova-ai-report', fn () => inertia('NovaAiReport'));
        });
    }

    protected function registerApiRoutes(): void
    {
        if ($this->app->routesAreCached()) {
            return;
        }

        Route::middleware(['nova', 'throttle:120,1', Authorize::class])
            ->domain(config('nova.domain', null))
            ->prefix('nova-vendor/nova-ai-report')
            ->group(__DIR__.'/../routes/api.php');
    }
}
