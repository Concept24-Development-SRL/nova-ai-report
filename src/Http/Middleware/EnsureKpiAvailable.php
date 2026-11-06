<?php

namespace Concept24\NovaAiReport\Http\Middleware;

use Closure;
use Concept24\NovaAiReport\Http\Support\KpiTables;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Answers 200 `{available: false}` on the KPI report endpoints when the Kpi module's tables are missing.
 */
class EnsureKpiAvailable
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! KpiTables::available()) {
            return response()->json(['available' => false, 'kpis' => (object) []]);
        }

        return $next($request);
    }
}
