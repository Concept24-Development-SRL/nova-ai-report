<?php

namespace Concept24\NovaAiReport\Http\Controllers;

use App\Modules\Kpi\Models\KpiDailySales;
use App\Modules\Kpi\Models\KpiMonthlyRollup;
use App\Modules\Kpi\Models\KpiWeeklyRollup;
use Concept24\NovaAiReport\Http\Support\DateRangeRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class SalesController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        ['from' => $from, 'to' => $to, 'compare_from' => $compareFrom, 'compare_to' => $compareTo] = DateRangeRequest::parse($request);

        $current  = $this->aggregate($from->toDateString(), $to->toDateString());
        $previous = $this->aggregate($compareFrom->toDateString(), $compareTo->toDateString());

        $series = KpiDailySales::query()
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->orderBy('date')
            ->get(['date', 'orders_value', 'orders_count', 'orders_avg_value', 'conversion_rate'])
            ->map(fn ($row) => [
                'date'            => $row->date->toDateString(),
                'revenue'         => round((float) $row->orders_value, 2),
                'orders'          => (int) $row->orders_count,
                'aov'             => round((float) $row->orders_avg_value, 2),
                'conversion_rate' => round((float) $row->conversion_rate, 4),
            ])
            ->values()
            ->all();

        $comparisonMetrics = [
            'revenue', 'orders_count', 'aov', 'units_sold',
            'new_customers', 'returning_customers', 'cancelled_orders',
            'discount_total', 'conversion_rate', 'cart_abandonment_rate',
            'abandoned_carts_count', 'abandoned_carts_value',
        ];

        $comparison = array_map(fn (string $metric) => [
            'metric'    => $metric,
            'current'   => $current[$metric],
            'previous'  => $previous[$metric],
            'delta_pct' => DateRangeRequest::delta((float) $current[$metric], (float) $previous[$metric]),
        ], $comparisonMetrics);

        $response = [
            'period'     => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'compare'    => ['from' => $compareFrom->toDateString(), 'to' => $compareTo->toDateString()],
            'kpis'       => $this->buildKpis($current, $previous),
            'series'     => $series,
            'comparison' => $comparison,
        ];

        $granularity = $request->input('granularity');
        if (in_array($granularity, ['weekly', 'monthly'], true)) {
            $response['rollup'] = $this->fetchRollup($granularity, $from->toDateString(), $to->toDateString());
        }

        return response()->json($response);
    }

    /** @return array<string, float|int> */
    private function aggregate(string $from, string $to): array
    {
        $row = KpiDailySales::query()
            ->whereBetween('date', [$from, $to])
            ->selectRaw('
                SUM(orders_value)          AS revenue,
                SUM(orders_count)          AS orders_count,
                SUM(units_sold)            AS units_sold,
                SUM(new_customers)         AS new_customers,
                SUM(returning_customers)   AS returning_customers,
                SUM(cancelled_orders)      AS cancelled_orders,
                SUM(discount_total)        AS discount_total,
                SUM(sessions_count)        AS sessions_count,
                SUM(abandoned_carts_count) AS abandoned_carts_count,
                SUM(abandoned_carts_value) AS abandoned_carts_value,
                AVG(conversion_rate)       AS conversion_rate,
                AVG(cart_abandonment_rate) AS cart_abandonment_rate
            ')
            ->first();

        $revenue      = round((float) ($row->revenue ?? 0), 2);
        $ordersCount  = (int) ($row->orders_count ?? 0);
        $aov          = $ordersCount > 0 ? round($revenue / $ordersCount, 2) : 0.0;

        return [
            'revenue'               => $revenue,
            'orders_count'          => $ordersCount,
            'aov'                   => $aov,
            'units_sold'            => (int) ($row->units_sold ?? 0),
            'new_customers'         => (int) ($row->new_customers ?? 0),
            'returning_customers'   => (int) ($row->returning_customers ?? 0),
            'cancelled_orders'      => (int) ($row->cancelled_orders ?? 0),
            'discount_total'        => round((float) ($row->discount_total ?? 0), 2),
            'sessions_count'        => (int) ($row->sessions_count ?? 0),
            'abandoned_carts_count' => (int) ($row->abandoned_carts_count ?? 0),
            'abandoned_carts_value' => round((float) ($row->abandoned_carts_value ?? 0), 2),
            'conversion_rate'       => round((float) ($row->conversion_rate ?? 0), 4),
            'cart_abandonment_rate' => round((float) ($row->cart_abandonment_rate ?? 0), 4),
        ];
    }

    /** @return array<string, array{current: mixed, previous: mixed, delta_pct: float|null}> */
    private function buildKpis(array $current, array $previous): array
    {
        $metrics = [
            'revenue', 'orders_count', 'aov', 'units_sold',
            'new_customers', 'returning_customers', 'cancelled_orders',
            'discount_total', 'conversion_rate', 'cart_abandonment_rate',
            'abandoned_carts_count', 'abandoned_carts_value',
        ];

        $kpis = [];
        foreach ($metrics as $m) {
            $kpis[$m] = [
                'current'   => $current[$m],
                'previous'  => $previous[$m],
                'delta_pct' => DateRangeRequest::delta((float) $current[$m], (float) $previous[$m]),
            ];
        }

        return $kpis;
    }

    /** @return array<int, mixed> */
    private function fetchRollup(string $granularity, string $from, string $to): array
    {
        if ($granularity === 'weekly') {
            return KpiWeeklyRollup::query()
                ->whereBetween('week_start', [$from, $to])
                ->where('domain', 'sales')
                ->orderBy('week_start')
                ->get()
                ->map(fn ($row) => [
                    'period_start' => $row->week_start->toDateString(),
                    'metrics'      => $row->metrics,
                ])
                ->values()
                ->all();
        }

        return KpiMonthlyRollup::query()
            ->whereBetween('month', [$from, $to])
            ->where('domain', 'sales')
            ->orderBy('month')
            ->get()
            ->map(fn ($row) => [
                'period_start' => $row->month->toDateString(),
                'metrics'      => $row->metrics,
            ])
            ->values()
            ->all();
    }
}
