<?php

namespace Concept24\NovaAiReport\Http\Support;

use Carbon\Carbon;
use Illuminate\Http\Request;

class DateRangeRequest
{
    /**
     * Parse date range params from the request.
     *
     * Defaults:
     *   - current period: last 30 days
     *   - compare period: prior 30 days (auto-computed when not provided)
     *
     * @return array{from: Carbon, to: Carbon, compare_from: Carbon, compare_to: Carbon}
     */
    public static function parse(Request $request): array
    {
        $to   = $request->filled('date_to') ? Carbon::parse($request->input('date_to'))->endOfDay() : Carbon::today()->endOfDay();
        $from = $request->filled('date_from') ? Carbon::parse($request->input('date_from'))->startOfDay() : Carbon::today()->subDays(29)->startOfDay();

        $lengthDays = $from->diffInDays($to) + 1;

        $compareTo   = $request->filled('compare_to') ? Carbon::parse($request->input('compare_to'))->endOfDay() : (clone $from)->subDay()->endOfDay();
        $compareFrom = $request->filled('compare_from') ? Carbon::parse($request->input('compare_from'))->startOfDay() : (clone $compareTo)->subDays($lengthDays - 1)->startOfDay();

        return [
            'from'         => $from,
            'to'           => $to,
            'compare_from' => $compareFrom,
            'compare_to'   => $compareTo,
        ];
    }

    /**
     * Calculate percentage delta between two values.
     * Returns null when previous is zero (division by zero guard).
     */
    public static function delta(?float $current, ?float $previous): ?float
    {
        if ($previous === null || $previous == 0.0) {
            return null;
        }

        return round((($current - $previous) / $previous) * 100, 2);
    }
}
