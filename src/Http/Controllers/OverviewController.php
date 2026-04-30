<?php

namespace Concept24\NovaAiReport\Http\Controllers;

use App\Modules\Kpi\Models\KpiDailySales;
use App\Modules\Kpi\Models\KpiDailyTraffic;
use Concept24\NovaAiReport\Http\Support\DateRangeRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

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
        ]);
    }
}
