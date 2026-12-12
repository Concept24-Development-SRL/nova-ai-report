<?php

namespace Concept24\NovaAiReport\Http\Support;

use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

class DateRangeRequest
{
    /** Cea mai lungă perioadă acceptată (zile): un interval de ani ar bloca interogările pe kpi_events. */
    public const MAX_DAYS = 731;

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
        $date = function (string $key, ?Carbon $default, bool $end) use ($request): ?Carbon {
            if (! $request->filled($key)) {
                return $default;
            }

            try {
                $value = Carbon::createFromFormat('!Y-m-d', substr((string) $request->input($key), 0, 10));
            } catch (\Throwable) {
                $value = false;
            }

            abort_if($value === false || $value->format('Y-m-d') !== substr((string) $request->input($key), 0, 10), 422, "Invalid date in {$key} (expected Y-m-d).");

            return $end ? $value->endOfDay() : $value->startOfDay();
        };

        $to   = $date('date_to', Carbon::today()->endOfDay(), true);
        $from = $date('date_from', Carbon::today()->subDays(29)->startOfDay(), false);

        abort_if($from->gt($to), 422, 'date_from must not be after date_to.');
        abort_if(self::days($from, $to) > self::MAX_DAYS, 422, 'The period can be at most '.self::MAX_DAYS.' days.');

        $lengthDays = self::days($from, $to);

        $compareTo   = $date('compare_to', (clone $from)->subDay()->endOfDay(), true);
        $compareFrom = $date('compare_from', (clone $compareTo)->subDays($lengthDays - 1)->startOfDay(), false);

        abort_if($compareFrom->gt($compareTo), 422, 'compare_from must not be after compare_to.');
        abort_if(self::days($compareFrom, $compareTo) > self::MAX_DAYS, 422, 'The comparison period can be at most '.self::MAX_DAYS.' days.');

        return [
            'from'         => $from,
            'to'           => $to,
            'compare_from' => $compareFrom,
            'compare_to'   => $compareTo,
        ];
    }

    /**
     * Perioada aleasă sus, ca număr de zile și ultima zi (sfera interesului lucrează pe zile încheiate la o dată); null când
     * cererea nu are `date_from` (cardul de pe tablou trimite doar 7 / 30 / 90 de zile).
     *
     * @return array{0: int, 1: CarbonImmutable}|null
     */
    public static function window(Request $request): ?array
    {
        if (! $request->filled('date_from')) {
            return null;
        }

        ['from' => $from, 'to' => $to] = self::parse($request);

        return [self::days($from, $to), CarbonImmutable::parse($to->toDateString())];
    }

    /** Zilele calendaristice dintre două date, capete incluse (Carbon 3 întoarce float la `diffInDays`). */
    public static function days(Carbon $from, Carbon $to): int
    {
        return (int) $from->copy()->startOfDay()->diffInDays($to->copy()->startOfDay()) + 1;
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
