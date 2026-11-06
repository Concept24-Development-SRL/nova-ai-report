<?php

namespace Concept24\NovaAiReport\Http\Controllers;

use App\Modules\Kpi\Models\KpiDailySales;
use App\Modules\Kpi\Models\KpiDailyTraffic;
use Carbon\Carbon;
use Concept24\NovaAiReport\Http\Support\DateRangeRequest;
use Concept24\NovaAiReport\Http\Support\KpiQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class OverviewController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        ['from' => $from, 'to' => $to, 'compare_from' => $compareFrom, 'compare_to' => $compareTo] = DateRangeRequest::parse($request);

        $current = KpiDailySales::query()
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->selectRaw('
                SUM(orders_value)          AS revenue,
                SUM(orders_count)          AS orders_count,
                SUM(sessions_count)        AS sessions,
                SUM(unique_customers)      AS unique_users,
                SUM(units_sold)            AS units_sold,
                AVG(conversion_rate)       AS conversion_rate,
                AVG(cart_abandonment_rate) AS cart_abandonment_rate
            ')
            ->first();

        $previous = KpiDailySales::query()
            ->whereBetween('date', [$compareFrom->toDateString(), $compareTo->toDateString()])
            ->selectRaw('
                SUM(orders_value)          AS revenue,
                SUM(orders_count)          AS orders_count,
                SUM(sessions_count)        AS sessions,
                SUM(unique_customers)      AS unique_users,
                AVG(conversion_rate)       AS conversion_rate,
                AVG(cart_abandonment_rate) AS cart_abandonment_rate
            ')
            ->first();

        $curRevenue  = (float) ($current->revenue ?? 0);
        $curOrders   = (int) ($current->orders_count ?? 0);
        $curSessions = (int) ($current->sessions ?? 0);
        $curUsers    = (int) ($current->unique_users ?? 0);
        $curAov      = $curOrders > 0 ? round($curRevenue / $curOrders, 2) : 0.0;
        $curCr       = round((float) ($current->conversion_rate ?? 0), 4);
        $curCar      = round((float) ($current->cart_abandonment_rate ?? 0), 4);

        $prevRevenue  = (float) ($previous->revenue ?? 0);
        $prevOrders   = (int) ($previous->orders_count ?? 0);
        $prevSessions = (int) ($previous->sessions ?? 0);
        $prevUsers    = (int) ($previous->unique_users ?? 0);
        $prevAov      = $prevOrders > 0 ? round($prevRevenue / $prevOrders, 2) : 0.0;
        $prevCr       = round((float) ($previous->conversion_rate ?? 0), 4);
        $prevCar      = round((float) ($previous->cart_abandonment_rate ?? 0), 4);

        $series = KpiDailySales::query()
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->orderBy('date')
            ->get(['date', 'orders_value', 'orders_count'])
            ->map(fn ($row) => [
                'date'    => $row->date->toDateString(),
                'revenue' => round((float) $row->orders_value, 2),
                'orders'  => (int) $row->orders_count,
            ])
            ->values()
            ->all();

        $breakdown = KpiDailyTraffic::query()
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->selectRaw('source, SUM(revenue) AS total_revenue, SUM(sessions) AS total_sessions')
            ->groupBy('source')
            ->orderByRaw('SUM(revenue) DESC')
            ->limit(5)
            ->get()
            ->map(fn ($row) => [
                // `label` / `value` sunt câmpurile pe care le citește graficul (KpiPartitionChart).
                'label'    => $row->source ?: '(direct)',
                'value'    => round((float) $row->total_revenue, 2),
                'source'   => $row->source,
                'revenue'  => round((float) $row->total_revenue, 2),
                'sessions' => (int) $row->total_sessions,
            ])
            ->values()
            ->all();

        return response()->json([
            'period'  => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'compare' => ['from' => $compareFrom->toDateString(), 'to' => $compareTo->toDateString()],
            'kpis'    => [
                'revenue'               => ['current' => $curRevenue,  'previous' => $prevRevenue,  'delta_pct' => DateRangeRequest::delta($curRevenue, $prevRevenue)],
                'orders_count'          => ['current' => $curOrders,   'previous' => $prevOrders,   'delta_pct' => DateRangeRequest::delta($curOrders, $prevOrders)],
                'sessions'              => ['current' => $curSessions, 'previous' => $prevSessions, 'delta_pct' => DateRangeRequest::delta($curSessions, $prevSessions)],
                'unique_users'          => ['current' => $curUsers,    'previous' => $prevUsers,    'delta_pct' => DateRangeRequest::delta($curUsers, $prevUsers)],
                'aov'                   => ['current' => $curAov,      'previous' => $prevAov,      'delta_pct' => DateRangeRequest::delta($curAov, $prevAov)],
                'conversion_rate'       => ['current' => $curCr,       'previous' => $prevCr,       'delta_pct' => DateRangeRequest::delta($curCr, $prevCr)],
                'cart_abandonment_rate' => ['current' => $curCar,      'previous' => $prevCar,      'delta_pct' => DateRangeRequest::delta($curCar, $prevCar)],
            ],
            'series'    => $series,
            'breakdown' => $breakdown,
            'channels'  => $this->channels($from, $to, $compareFrom, $compareTo),
        ]);
    }

    /**
     * Canale de vânzare: asistentul AI din magazin și traficul din asistenți AI externi.
     * `null` când modulul Kpi nu are tabelele (e oprit).
     *
     * @return array<string, mixed>|null
     */
    private function channels(Carbon $from, Carbon $to, Carbon $compareFrom, Carbon $compareTo): ?array
    {
        if (! Schema::hasTable('kpi_events') || ! Schema::hasTable('kpi_sessions')) {
            return null;
        }

        return [
            'assistant' => [
                'current'  => $this->assistantStats($from, $to),
                'previous' => $this->assistantStats($compareFrom, $compareTo),
            ],
            'ai_traffic' => [
                'current'  => $this->aiTrafficStats($from, $to),
                'previous' => $this->aiTrafficStats($compareFrom, $compareTo),
            ],
        ];
    }

    /**
     * Regula de atribuire este cea din KpiSchemaProvider (secțiunea „Canale de vânzare”).
     *
     * @return array{clicks: int, orders: int, revenue: float}
     */
    private function assistantStats(Carbon $from, Carbon $to): array
    {
        $range = [$from->toDateTimeString(), $to->toDateTimeString()];

        $clicks = (int) KpiQuery::events()
            ->where('event_name', 'select_item')
            ->whereRaw("params->>'$.channel' = ?", ['assistant'])
            ->whereBetween('created_at', $range)
            ->distinct()
            ->count('session_id');

        $attributed = KpiQuery::events('p')
            ->where('p.event_name', 'purchase')
            ->where('p.source', 'backend')
            ->whereBetween('p.created_at', $range)
            ->whereExists(function ($q) {
                $q->select(DB::raw(1))
                    ->from('kpi_events as a')
                    ->where('a.event_name', 'select_item')
                    ->whereRaw("a.params->>'$.channel' = ?", ['assistant'])
                    ->whereColumn('a.session_id', 'p.session_id')
                    ->whereColumn('a.product_id', 'p.product_id')
                    ->whereColumn('a.created_at', '<=', 'p.created_at');
            })
            ->selectRaw('COUNT(DISTINCT p.order_id) AS orders, COALESCE(SUM(p.numeric_value), 0) AS revenue')
            ->first();

        return [
            'clicks'  => $clicks,
            'orders'  => (int) ($attributed->orders ?? 0),
            'revenue' => round((float) ($attributed->revenue ?? 0), 2),
        ];
    }

    /** @return array{sessions: int, conversions: int, revenue: float, by_source: array<int, array{source: string, sessions: int}>} */
    private function aiTrafficStats(Carbon $from, Carbon $to): array
    {
        $base = fn () => KpiQuery::sessions()
            ->where('medium', 'ai')
            ->whereBetween('started_at', [$from->toDateTimeString(), $to->toDateTimeString()]);

        $totals = $base()
            ->selectRaw('COUNT(*) AS sessions, COALESCE(SUM(has_purchase), 0) AS conversions, COALESCE(SUM(total_value), 0) AS revenue')
            ->first();

        $bySource = $base()
            ->selectRaw('source, COUNT(*) AS sessions')
            ->groupBy('source')
            ->orderByRaw('COUNT(*) DESC')
            ->limit(5)
            ->get()
            ->map(fn ($row) => ['source' => $row->source ?: '(direct)', 'sessions' => (int) $row->sessions])
            ->all();

        return [
            'sessions'    => (int) ($totals->sessions ?? 0),
            'conversions' => (int) ($totals->conversions ?? 0),
            'revenue'     => round((float) ($totals->revenue ?? 0), 2),
            'by_source'   => $bySource,
        ];
    }
}
