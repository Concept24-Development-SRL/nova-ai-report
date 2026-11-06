<?php

use Concept24\NovaAiReport\Http\Controllers\BiAgentController;
use Concept24\NovaAiReport\Http\Controllers\ConversationController;
use Concept24\NovaAiReport\Http\Controllers\ExportController;
use Concept24\NovaAiReport\Http\Controllers\FunnelsController;
use Concept24\NovaAiReport\Http\Controllers\OverviewController;
use Concept24\NovaAiReport\Http\Controllers\ProductsController;
use Concept24\NovaAiReport\Http\Controllers\PromptController;
use Concept24\NovaAiReport\Http\Controllers\SalesController;
use Concept24\NovaAiReport\Http\Controllers\SearchController;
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

    Route::get('/traffic', [TrafficController::class, 'show']);

    Route::get('/ux', [UxController::class, 'show']);

    Route::get('/products', [ProductsController::class, 'show']);

    Route::get('/search', [SearchController::class, 'show']);

    Route::get('/funnels', [FunnelsController::class, 'show']);
});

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
