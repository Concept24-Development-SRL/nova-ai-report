<?php

use Concept24\NovaAiReport\Http\Controllers\FunnelsController;
use Concept24\NovaAiReport\Http\Controllers\OverviewController;
use Concept24\NovaAiReport\Http\Controllers\ProductsController;
use Concept24\NovaAiReport\Http\Controllers\SalesController;
use Concept24\NovaAiReport\Http\Controllers\TrafficController;
use Concept24\NovaAiReport\Http\Controllers\UxController;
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

Route::get('/overview', [OverviewController::class, 'show']);

Route::get('/sales', [SalesController::class, 'show']);

Route::get('/traffic', [TrafficController::class, 'show']);

Route::get('/ux', [UxController::class, 'show']);

Route::get('/products', [ProductsController::class, 'show']);

Route::get('/funnels', [FunnelsController::class, 'show']);
