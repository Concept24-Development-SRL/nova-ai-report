<?php

namespace Concept24\NovaAiReport\Http\Middleware;

use Closure;
use Concept24\NovaAiReport\NovaAiReport;
use Illuminate\Http\Request;
use Laravel\Nova\Nova;
use Symfony\Component\HttpFoundation\Response;

class Authorize
{
    public function handle(Request $request, Closure $next): Response
    {
        $tool = collect(Nova::registeredTools())
            ->first(fn ($t) => $t instanceof NovaAiReport);

        abort_unless(optional($tool)->authorize($request), 403);

        return $next($request);
    }
}
