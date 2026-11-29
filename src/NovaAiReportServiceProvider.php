<?php

namespace Concept24\NovaAiReport;

use Concept24\NovaAiReport\Http\Middleware\Authorize;
use Concept24\NovaAiReport\Services\BiAgentOrchestrator;
use Concept24\NovaAiReport\Services\KpiQuerySanitizer;
use Concept24\NovaAiReport\Services\KpiSchemaProvider;
use Concept24\NovaAiReport\Services\OpenRouterClient;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Laravel\Nova\Http\Middleware\Authenticate;
use Laravel\Nova\Http\Middleware\Authorize as NovaAuthorize;
use Laravel\Nova\Nova;

class NovaAiReportServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/nova-ai-report.php', 'nova-ai-report');

        $this->app->singleton(KpiQuerySanitizer::class);
        $this->app->singleton(KpiSchemaProvider::class);
        $this->app->singleton(OpenRouterClient::class);
        $this->app->singleton(BiAgentOrchestrator::class);
    }

    public function boot(): void
    {
        $this->loadTranslationsFrom(__DIR__.'/../resources/lang', 'nova-ai-report');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'nova-ai-report');
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        $this->publishes([
            __DIR__.'/../config/nova-ai-report.php' => config_path('nova-ai-report.php'),
        ], 'nova-ai-report-config');

        $this->publishes([
            __DIR__.'/../database/migrations' => database_path('migrations'),
        ], 'nova-ai-report-migrations');

        Nova::serving(function () {
            NovaAiReport::registerAssets();

            $locale = app()->getLocale();
            $path   = __DIR__."/../resources/lang/{$locale}.json";
            if (! file_exists($path)) {
                $path = __DIR__.'/../resources/lang/en.json';
            }
            $translations = file_exists($path)
                ? (json_decode(file_get_contents($path), true) ?? [])
                : [];
            if (! empty($translations)) {
                Nova::translations($translations);
            }
        });

        $this->app->booted(function () {
            $this->registerInertiaRoute();
            $this->registerApiRoutes();
        });
    }

    protected function registerInertiaRoute(): void
    {
        /* Nova::router() fără argumente aplică doar `nova.middleware` (web + Inertia) — fără login. Ca în stub-ul
           de tool Nova: autentificare Nova + gate-ul viewNova + permisiunea tool-ului (canSee). */
        Nova::router(['nova', Authenticate::class, NovaAuthorize::class, Authorize::class])->group(function ($router) {
            $router->get('/nova-ai-report', fn () => inertia('NovaAiReport'));
        });
    }

    protected function registerApiRoutes(): void
    {
        if ($this->app->routesAreCached()) {
            return;
        }

        Route::middleware(['nova:api', 'throttle:120,1', Authorize::class])
            ->domain(config('nova.domain', null))
            ->prefix('nova-vendor/nova-ai-report')
            ->group(__DIR__.'/../routes/api.php');
    }
}
