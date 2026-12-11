<?php

use Concept24\NovaAiReport\Http\Controllers\AbandonedCartsController;
use Concept24\NovaAiReport\Http\Controllers\AcquisitionController;
use Concept24\NovaAiReport\Http\Controllers\BiAgentController;
use Concept24\NovaAiReport\Http\Controllers\ConversationController;
use Concept24\NovaAiReport\Http\Controllers\CustomerProfileController;
use Concept24\NovaAiReport\Http\Controllers\EventsController;
use Concept24\NovaAiReport\Http\Controllers\ExportController;
use Concept24\NovaAiReport\Http\Controllers\FunnelsController;
use Concept24\NovaAiReport\Http\Controllers\InterestDetailsController;
use Concept24\NovaAiReport\Http\Controllers\InterestsController;
use Concept24\NovaAiReport\Http\Controllers\OverviewController;
use Concept24\NovaAiReport\Http\Controllers\PagesController;
use Concept24\NovaAiReport\Http\Controllers\ProductsController;
use Concept24\NovaAiReport\Http\Controllers\PromptController;
use Concept24\NovaAiReport\Http\Controllers\RealtimeController;
use Concept24\NovaAiReport\Http\Controllers\RecommendationsController;
use Concept24\NovaAiReport\Http\Controllers\RetentionController;
use Concept24\NovaAiReport\Http\Controllers\SalesController;
use Concept24\NovaAiReport\Http\Controllers\SearchController;
use Concept24\NovaAiReport\Http\Controllers\SegmentsController;
use Concept24\NovaAiReport\Http\Controllers\TrafficController;
use Concept24\NovaAiReport\Http\Controllers\UxController;
use Concept24\NovaAiReport\Http\Middleware\EnsureKpiAvailable;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| KPI Reports API Routes
|--------------------------------------------------------------------------
| All routes are prefixed with nova-vendor/nova-ai-report and protected by
| the Nova + Authorize middleware (see NovaAiReportServiceProvider).
|
| Query params accepted by all endpoints:
|   date_from      (Y-m-d)  — start of the primary period
|   date_to        (Y-m-d)  — end of the primary period
|   compare_from   (Y-m-d)  — start of the comparison period (optional)
|   compare_to     (Y-m-d)  — end of the comparison period (optional)
*/

Route::middleware(EnsureKpiAvailable::class)->group(function () {
    Route::get('/overview', [OverviewController::class, 'show']);

    Route::get('/sales', [SalesController::class, 'show']);

    Route::get('/sales/abandoned-carts', [AbandonedCartsController::class, 'index']);

    Route::get('/sales/abandoned-carts/export', [AbandonedCartsController::class, 'export']);

    Route::get('/traffic', [TrafficController::class, 'show']);

    Route::get('/acquisition', [AcquisitionController::class, 'show']);

    Route::get('/ux', [UxController::class, 'show']);

    Route::get('/products', [ProductsController::class, 'show']);

    Route::get('/products/export', [ProductsController::class, 'export']);

    Route::get('/search', [SearchController::class, 'show']);

    Route::get('/funnels', [FunnelsController::class, 'show']);

    Route::get('/recommendations', [RecommendationsController::class, 'show']);

    Route::get('/realtime', [RealtimeController::class, 'show']);

    Route::get('/pages', [PagesController::class, 'index']);

    Route::get('/pages/plot', [PagesController::class, 'plot']);

    Route::get('/pages/detail', [PagesController::class, 'detail']);

    Route::get('/events', [EventsController::class, 'show']);

    Route::get('/events/plot', [EventsController::class, 'plot']);

    Route::get('/events/detail', [EventsController::class, 'detail']);

    Route::get('/segments/options', [SegmentsController::class, 'options']);

    Route::get('/kpi/interests', [InterestsController::class, 'show']);

    Route::get('/kpi/interests/detail', [InterestDetailsController::class, 'show']);

    Route::get('/kpi/interests/export', [InterestDetailsController::class, 'export']);

    Route::post('/kpi/interests/dismiss', [InterestDetailsController::class, 'dismiss']);
});

/* Profilul clientului: cardul de pe fișa clientului (se reverifică dreptul pe client) și agregatul din fila Interese. */
Route::get('/customer-profile/{id}', [CustomerProfileController::class, 'show'])->whereNumber('id');
Route::post('/customer-profile/{id}/opt-out', [CustomerProfileController::class, 'optOut'])->whereNumber('id');
Route::post('/customer-profile/{id}/build', [CustomerProfileController::class, 'build'])->whereNumber('id')->middleware('throttle:6,1');
Route::post('/customer-profile/{id}/preview', [CustomerProfileController::class, 'preview'])->whereNumber('id')->middleware('throttle:6,1');
Route::get('/customer-profiles/aggregate', [CustomerProfileController::class, 'aggregate']);

/* Retenția: partea clienți (din comenzi) funcționează și cu modulul Kpi oprit; partea vizitatori verifică singură kpi_sessions. */
Route::get('/retention/customers', [RetentionController::class, 'customers']);
Route::get('/retention/visitors', [RetentionController::class, 'visitors']);

Route::prefix('bi-agent')->group(function () {
    Route::post('chat', [BiAgentController::class, 'chat'])
        ->middleware('throttle:'.config('nova-ai-report.rate_limit', '30,1'));

    Route::get('usage', [BiAgentController::class, 'usage']);

    Route::get('config', [BiAgentController::class, 'config']);

    Route::get('credits', [BiAgentController::class, 'credits']);

    Route::get('conversations', [ConversationController::class, 'index']);
    Route::post('conversations', [ConversationController::class, 'store']);
    Route::get('conversations/{id}', [ConversationController::class, 'show']);
    Route::patch('conversations/{id}', [ConversationController::class, 'update']);
    Route::delete('conversations/{id}', [ConversationController::class, 'destroy']);

    Route::get('prompts', [PromptController::class, 'index']);
    Route::post('prompts', [PromptController::class, 'store']);
    Route::patch('prompts/{id}', [PromptController::class, 'update']);
    Route::delete('prompts/{id}', [PromptController::class, 'destroy']);

    Route::post('export', [ExportController::class, 'generate']);
});
