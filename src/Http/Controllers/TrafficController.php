<?php

namespace Concept24\NovaAiReport\Http\Controllers;

use App\Modules\Kpi\Models\KpiDailyTraffic;
use Concept24\NovaAiReport\Http\Support\DateRangeRequest;
use Concept24\NovaAiReport\Http\Support\KpiQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Schema;

class TrafficController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        ['from' => $from, 'to' => $to, 'compare_from' => $compareFrom, 'compare_to' => $compareTo] = DateRangeRequest::parse($request);

        $current  = $this->aggregatePeriod($from->toDateString(), $to->toDateString());
        $previous = $this->aggregatePeriod($compareFrom->toDateString(), $compareTo->toDateString());

        $series = KpiDailyTraffic::query()
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->selectRaw('
                date,
                SUM(sessions)      AS sessions,
                SUM(unique_users)  AS unique_users,
                SUM(page_views)    AS page_views,
                SUM(sessions)      AS _sessions_for_weight,
                SUM(bounce_rate * sessions) AS _bounce_weighted
            ')
            ->groupBy('date')
            ->orderBy('date')
            ->get()
            ->map(fn ($row) => [
                'date'         => $row->date instanceof \DateTimeInterface ? $row->date->format('Y-m-d') : $row->date,
                'sessions'     => (int) $row->sessions,
                'unique_users' => (int) $row->unique_users,
                'page_views'   => (int) $row->page_views,
                'bounce_rate'  => $row->sessions > 0
                    ? round((float) $row->_bounce_weighted / (float) $row->sessions, 4)
                    : 0.0,
            ])
            ->values()
            ->all();

        $totalSessions = (int) ($current->total_sessions ?? 0);

        $breakdownSource = KpiDailyTraffic::query()
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->selectRaw('
                source,
                SUM(sessions) AS sessions,
                SUM(revenue)  AS revenue
            ')
            ->groupBy('source')
            ->orderByRaw('SUM(sessions) DESC')
            ->limit(10)
            ->get()
            ->map(fn ($row) => [
                'source'    => $row->source,
                'sessions'  => (int) $row->sessions,
                'revenue'   => round((float) $row->revenue, 2),
                'share_pct' => $totalSessions > 0
                    ? round((int) $row->sessions / $totalSessions * 100, 2)
                    : 0.0,
            ])
            ->values()
            ->all();

        $breakdownMedium = KpiDailyTraffic::query()
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->selectRaw('
                medium,
                SUM(sessions) AS sessions,
                SUM(revenue)  AS revenue
            ')
            ->groupBy('medium')
            ->orderByRaw('SUM(sessions) DESC')
            ->limit(10)
            ->get()
            ->map(fn ($row) => [
                'medium'    => $row->medium,
                'sessions'  => (int) $row->sessions,
                'revenue'   => round((float) $row->revenue, 2),
                'share_pct' => $totalSessions > 0
                    ? round((int) $row->sessions / $totalSessions * 100, 2)
                    : 0.0,
            ])
            ->values()
            ->all();

        $curSessions    = (int) ($current->total_sessions ?? 0);
        $curUsers       = (int) ($current->total_users ?? 0);
        $curPageViews   = (int) ($current->total_page_views ?? 0);
        $curConversions = (int) ($current->total_conversions ?? 0);
        $curRevenue     = round((float) ($current->total_revenue ?? 0), 2);
        $curBounce      = $curSessions > 0 ? round((float) ($current->bounce_weighted ?? 0) / $curSessions, 4) : 0.0;
        $curPps         = $curSessions > 0 ? round((float) ($current->pps_weighted ?? 0) / $curSessions, 4) : 0.0;
        $curDuration    = $curSessions > 0 ? (int) round((float) ($current->duration_weighted ?? 0) / $curSessions) : 0;

        $prevSessions    = (int) ($previous->total_sessions ?? 0);
        $prevUsers       = (int) ($previous->total_users ?? 0);
        $prevPageViews   = (int) ($previous->total_page_views ?? 0);
        $prevConversions = (int) ($previous->total_conversions ?? 0);
        $prevRevenue     = round((float) ($previous->total_revenue ?? 0), 2);
        $prevBounce      = $prevSessions > 0 ? round((float) ($previous->bounce_weighted ?? 0) / $prevSessions, 4) : 0.0;
        $prevPps         = $prevSessions > 0 ? round((float) ($previous->pps_weighted ?? 0) / $prevSessions, 4) : 0.0;
        $prevDuration    = $prevSessions > 0 ? (int) round((float) ($previous->duration_weighted ?? 0) / $prevSessions) : 0;

        return response()->json([
            'period'  => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'compare' => ['from' => $compareFrom->toDateString(), 'to' => $compareTo->toDateString()],
            'kpis'    => [
                'sessions'                 => ['current' => $curSessions,  'previous' => $prevSessions,  'delta_pct' => DateRangeRequest::delta($curSessions, $prevSessions)],
                'unique_users'             => ['current' => $curUsers,     'previous' => $prevUsers,     'delta_pct' => DateRangeRequest::delta($curUsers, $prevUsers)],
                'page_views'               => ['current' => $curPageViews, 'previous' => $prevPageViews, 'delta_pct' => DateRangeRequest::delta($curPageViews, $prevPageViews)],
                'bounce_rate'              => ['current' => $curBounce,    'previous' => $prevBounce,    'delta_pct' => DateRangeRequest::delta($curBounce, $prevBounce)],
                'avg_session_duration_sec' => ['current' => $curDuration,  'previous' => $prevDuration,  'delta_pct' => DateRangeRequest::delta($curDuration, $prevDuration)],
                'pages_per_session'        => ['current' => $curPps,       'previous' => $prevPps,       'delta_pct' => DateRangeRequest::delta($curPps, $prevPps)],
                'conversions'              => ['current' => $curConversions, 'previous' => $prevConversions, 'delta_pct' => DateRangeRequest::delta($curConversions, $prevConversions)],
                'revenue'                  => ['current' => $curRevenue,   'previous' => $prevRevenue,   'delta_pct' => DateRangeRequest::delta($curRevenue, $prevRevenue)],
            ],
            'series'           => $series,
            'breakdown_source' => $breakdownSource,
            'breakdown_medium' => $breakdownMedium,
            'technology'       => $this->technology($from->format('Y-m-d H:i:s'), $to->format('Y-m-d H:i:s.v')),
        ]);
    }

    /**
     * Tehnologia și limba vizitatorilor din `kpi_sessions` (sesiuni care au început în perioadă): sesiuni, comenzi,
     * rata de conversie și venit, pe browser, sistem de operare, rezoluție (top 10), limba browserului și limba site-ului.
     *
     * @return array<string, list<array{value: string, sessions: int, orders: int, conversion_rate: float, revenue: float}>>
     */
    private function technology(string $from, string $to): array
    {
        $groups = ['browser' => 'browser', 'os' => 'os', 'screen' => 'screen', 'language' => 'language', 'site_locale' => 'site_locale'];

        if (! Schema::hasTable('kpi_sessions') || ! Schema::hasColumn('kpi_sessions', 'site_locale')) {
            return array_map(fn (): array => [], $groups);
        }

        return collect($groups)->map(fn (string $column): array => KpiQuery::sessions()
            ->whereBetween('started_at', [$from, $to])->whereNotNull($column)
            ->selectRaw("{$column} AS value, COUNT(*) AS sessions, SUM(has_purchase) AS orders, COALESCE(SUM(total_value), 0) AS revenue")
            ->groupBy($column)->orderByRaw('COUNT(*) DESC')->limit(10)->get()
            ->map(fn ($row): array => [
                'value'           => (string) $row->value,
                'sessions'        => (int) $row->sessions,
                'orders'          => (int) $row->orders,
                'conversion_rate' => $row->sessions > 0 ? round($row->orders / $row->sessions * 100, 2) : 0.0,
                'revenue'         => round((float) $row->revenue, 2),
            ])->all())->all();
    }

    private function aggregatePeriod(string $from, string $to): object
    {
        return KpiDailyTraffic::query()
            ->whereBetween('date', [$from, $to])
            ->selectRaw('
                SUM(sessions)                               AS total_sessions,
                SUM(unique_users)                           AS total_users,
                SUM(page_views)                             AS total_page_views,
                SUM(conversions)                            AS total_conversions,
                SUM(revenue)                                AS total_revenue,
                SUM(bounce_rate * sessions)                 AS bounce_weighted,
                SUM(pages_per_session * sessions)           AS pps_weighted,
                SUM(avg_session_duration_sec * sessions)    AS duration_weighted
            ')
            ->first() ?? (object) [];
    }
}
