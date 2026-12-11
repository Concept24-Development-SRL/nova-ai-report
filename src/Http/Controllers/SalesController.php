<?php

namespace Concept24\NovaAiReport\Http\Controllers;

use App\Modules\Kpi\Models\KpiDailySales;
use App\Modules\Kpi\Models\KpiMonthlyRollup;
use App\Modules\Kpi\Models\KpiWeeklyRollup;
use Carbon\Carbon;
use Concept24\NovaAiReport\Http\Support\DateRangeRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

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
            'period'          => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'compare'         => ['from' => $compareFrom->toDateString(), 'to' => $compareTo->toDateString()],
            'kpis'            => $this->buildKpis($current, $previous),
            'series'          => $series,
            'comparison'      => $comparison,
            'abandoned_carts' => $this->abandonedCarts($from, $to, $compareFrom, $compareTo),
        ];

        $granularity = $request->input('granularity');
        if (in_array($granularity, ['weekly', 'monthly'], true)) {
            $response['rollup'] = $this->fetchRollup($granularity, $from->toDateString(), $to->toDateString());
        }

        return response()->json($response);
    }

    /**
     * Coșurile abandonate în perioadă (din `kpi_abandoned_carts`) și ce s-a recuperat din ele; `null` când tabelul lipsește.
     * Recuperat = coșul abandonat în perioadă la care clientul a plasat apoi o comandă (în 30 de zile). Rata de
     * recuperare se calculează și separat pentru coșurile cu și fără mail de reamintire, doar pe coșurile clienților cu cont
     * (vizitatorii nu pot primi mail). Mailul de reamintire pleacă doar abonaților la newsletter: comparația cu / fără
     * reamintire compară grupuri diferite și nu arată efectul mailului.
     *
     * @return array{current: array<string, mixed>, previous: array<string, mixed>, automation: array<string, mixed>|null}|null
     */
    private function abandonedCarts(Carbon $from, Carbon $to, Carbon $compareFrom, Carbon $compareTo): ?array
    {
        if (! Schema::hasTable('kpi_abandoned_carts')) {
            return null;
        }

        return [
            'current'    => $this->abandonedCartsBetween($from, $to),
            'previous'   => $this->abandonedCartsBetween($compareFrom, $compareTo),
            'automation' => $this->abandonedCartsAutomation($from, $to),
        ];
    }

    /** @return array<string, mixed> */
    private function abandonedCartsBetween(Carbon $from, Carbon $to): array
    {
        $row = DB::table('kpi_abandoned_carts')
            ->whereBetween('abandoned_at', [$from->copy()->startOfDay()->toDateTimeString(), $to->copy()->endOfDay()->toDateTimeString()])
            ->selectRaw('
                COUNT(*) AS abandoned,
                COALESCE(SUM(cart_value), 0) AS abandoned_value,
                COALESCE(SUM(recovered_at IS NOT NULL), 0) AS recovered,
                COALESCE(SUM(CASE WHEN recovered_at IS NOT NULL THEN cart_value ELSE 0 END), 0) AS recovered_value,
                COALESCE(SUM(reminder_sent_at IS NOT NULL), 0) AS with_reminder,
                COALESCE(SUM(reminder_sent_at IS NOT NULL AND recovered_at IS NOT NULL), 0) AS with_reminder_recovered,
                COALESCE(SUM(user_id IS NOT NULL AND reminder_sent_at IS NULL), 0) AS without_reminder,
                COALESCE(SUM(user_id IS NOT NULL AND reminder_sent_at IS NULL AND recovered_at IS NOT NULL), 0) AS without_reminder_recovered,
                COALESCE(SUM(user_id IS NULL AND reminder_sent_at IS NULL), 0) AS guest_count,
                COALESCE(SUM(CASE WHEN user_id IS NULL AND reminder_sent_at IS NULL THEN cart_value ELSE 0 END), 0) AS guest_value,
                COALESCE(SUM(user_id IS NULL AND reminder_sent_at IS NULL AND recovered_at IS NOT NULL), 0) AS guest_recovered,
                COALESCE(SUM(recovered_at IS NOT NULL AND TIMESTAMPDIFF(MINUTE, abandoned_at, recovered_at) < 60), 0) AS rec_1h,
                COALESCE(SUM(recovered_at IS NOT NULL AND TIMESTAMPDIFF(MINUTE, abandoned_at, recovered_at) >= 60 AND TIMESTAMPDIFF(MINUTE, abandoned_at, recovered_at) < 1440), 0) AS rec_24h,
                COALESCE(SUM(recovered_at IS NOT NULL AND TIMESTAMPDIFF(MINUTE, abandoned_at, recovered_at) >= 1440 AND TIMESTAMPDIFF(MINUTE, abandoned_at, recovered_at) < 4320), 0) AS rec_3d,
                COALESCE(SUM(recovered_at IS NOT NULL AND TIMESTAMPDIFF(MINUTE, abandoned_at, recovered_at) >= 4320), 0) AS rec_over
            ')
            ->first();

        $abandoned    = (int) $row->abandoned;
        $withReminder = (int) $row->with_reminder;
        $without      = (int) $row->without_reminder;
        $rate         = fn (int $part, int $whole): ?float => $whole > 0 ? round($part / $whole * 100, 2) : null;

        return [
            'abandoned'        => $abandoned,
            'abandoned_value'  => round((float) $row->abandoned_value, 2),
            'recovered'        => (int) $row->recovered,
            'recovered_value'  => round((float) $row->recovered_value, 2),
            'recovery_rate'    => $rate((int) $row->recovered, $abandoned),
            'with_reminder'    => ['abandoned' => $withReminder, 'recovered' => (int) $row->with_reminder_recovered, 'recovery_rate' => $rate((int) $row->with_reminder_recovered, $withReminder)],
            'without_reminder' => ['abandoned' => $without, 'recovered' => (int) $row->without_reminder_recovered, 'recovery_rate' => $rate((int) $row->without_reminder_recovered, $without)],
            'without_account'  => ['count' => (int) $row->guest_count, 'value' => round((float) $row->guest_value, 2)],
            'no_account'       => ['abandoned' => (int) $row->guest_count, 'recovered' => (int) $row->guest_recovered, 'recovery_rate' => $rate((int) $row->guest_recovered, (int) $row->guest_count)],
            'recovery_time'    => ['under_1h' => (int) $row->rec_1h, 'under_24h' => (int) $row->rec_24h, 'under_3d' => (int) $row->rec_3d, 'over_3d' => (int) $row->rec_over],
        ];
    }

    /**
     * Efectul automatizării „Coș abandonat” în perioadă: grupul de test față de cel de control și, pe pas de mail,
     * trimis → click → recuperat. `null` când tabelele automatizărilor lipsesc sau niciun episod din perioadă nu a intrat într-un flux.
     *
     * @return array<string, mixed>|null
     */
    private function abandonedCartsAutomation(Carbon $from, Carbon $to): ?array
    {
        if (! Schema::hasTable('automation_enrolments') || ! Schema::hasTable('automation_messages') || ! Schema::hasTable('automation_flows')) {
            return null;
        }

        $range = [$from->copy()->startOfDay()->toDateTimeString(), $to->copy()->endOfDay()->toDateTimeString()];
        $base  = fn () => DB::table('kpi_abandoned_carts as a')
            ->join('automation_enrolments as e', 'e.subject_key', '=', DB::raw("CONCAT('cart_episode:', a.id)"))
            ->whereBetween('a.abandoned_at', $range)
            ->where('e.eligible', 1);

        $groups = $base()->selectRaw('
            e.holdout AS holdout,
            COUNT(DISTINCT a.id) AS enrolled,
            COUNT(DISTINCT CASE WHEN a.recovered_at IS NOT NULL THEN a.id END) AS recovered
        ')->groupBy('e.holdout')->get()->keyBy(fn ($r) => (int) $r->holdout);

        if ($groups->isEmpty()) {
            return null;
        }

        $group = function (int $holdout) use ($groups): array {
            $enrolled  = (int) ($groups[$holdout]->enrolled ?? 0);
            $recovered = (int) ($groups[$holdout]->recovered ?? 0);

            return ['enrolled' => $enrolled, 'recovered' => $recovered, 'recovery_rate' => $enrolled > 0 ? round($recovered / $enrolled * 100, 2) : null];
        };

        $steps = $base()
            ->join('automation_messages as m', 'm.enrolment_id', '=', 'e.id')
            ->where('m.holdout', 0)->whereNotNull('m.sent_at')
            ->selectRaw('
                m.flow_id AS flow_id,
                m.step_id AS step_id,
                COUNT(*) AS sent,
                COALESCE(SUM(m.clicked_at IS NOT NULL), 0) AS clicked,
                COALESCE(SUM(a.recovered_at IS NOT NULL AND a.recovered_at > m.sent_at), 0) AS recovered,
                MIN(m.sent_at) AS first_sent
            ')
            ->groupBy('m.flow_id', 'm.step_id')
            ->orderBy('m.flow_id')->orderBy('first_sent')
            ->get()
            ->map(fn ($r): array => [
                'flow_id'    => (int) $r->flow_id,
                'step_id'    => $r->step_id,
                'sent'       => (int) $r->sent,
                'clicked'    => (int) $r->clicked,
                'recovered'  => (int) $r->recovered,
                'click_rate' => $r->sent > 0 ? round($r->clicked / $r->sent * 100, 2) : null,
                'order_rate' => $r->sent > 0 ? round($r->recovered / $r->sent * 100, 2) : null,
            ])->all();

        $flowIds = $base()->distinct()->pluck('e.flow_id')->all();

        return [
            'test'    => $group(0),
            'control' => $group(1),
            'steps'   => $steps,
            'flows'   => DB::table('automation_flows')->whereIn('id', $flowIds)->orderBy('id')->get(['id', 'name'])
                ->map(fn ($f): array => ['id' => (int) $f->id, 'name' => (string) $f->name])->all(),
        ];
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
