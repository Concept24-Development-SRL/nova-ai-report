<?php

namespace Concept24\NovaAiReport\Http\Controllers;

use Carbon\Carbon;
use Concept24\NovaAiReport\Http\Support\DateRangeRequest;
use Concept24\NovaAiReport\Http\Support\KpiQuery;
use Concept24\NovaAiReport\Http\Support\Segment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * AI Report › Retenție. Partea A (clienți, din comenzi) nu depinde de modulul Kpi; partea B (vizitatori, din
 * kpi_sessions.cookie_id) da și răspunde `{available:false}` când tabelele/coloanele lipsesc.
 *
 * Regula de identificare a clientului (partea A): cheia = `user_id` când comanda e pe cont, altfel emailul comenzii
 * (`user_email`, normalizat: trim + minuscule); comenzile fără niciunul sunt ignorate. Comenzile șterse (soft delete)
 * și cele cu status „anulat%” (aceeași regulă ca SalesAggregator) nu contează. Un client care a comandat întâi ca oaspete
 * și apoi cu cont e numărat ca două chei (comenzile nu au o legătură sigură între ele).
 */
class RetentionController extends Controller
{
    private const COHORT_MONTHS = 12;

    private const COHORT_WEEKS = 12;

    private const TOP_CUSTOMERS = 10;

    public function customers(Request $request): JsonResponse
    {
        ['from' => $from, 'to' => $to, 'compare_from' => $compareFrom, 'compare_to' => $compareTo] = DateRangeRequest::parse($request);

        $current  = $this->customerMetrics($from, $to);
        $previous = $this->customerMetrics($compareFrom, $compareTo);

        $kpis = [];
        foreach ($current as $metric => $value) {
            $kpis[$metric] = [
                'current'   => $value,
                'previous'  => $previous[$metric],
                'delta_pct' => DateRangeRequest::delta($value === null ? null : (float) $value, $previous[$metric] === null ? null : (float) $previous[$metric]),
            ];
        }

        return response()->json([
            'period'        => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'compare'       => ['from' => $compareFrom->toDateString(), 'to' => $compareTo->toDateString()],
            'kpis'          => $kpis,
            'cohorts'       => $this->customerCohorts($to),
            'top_customers' => $this->withCustomerDetails($this->topCustomers($to), (bool) $request->user()?->hasAnyRole(['Super Admin'])),
        ]);
    }

    public function visitors(Request $request): JsonResponse
    {
        if (! $this->visitorsAvailable()) {
            return response()->json(['available' => false, 'kpis' => (object) []]);
        }

        ['from' => $from, 'to' => $to] = DateRangeRequest::parse($request);

        return response()->json([
            'available'    => true,
            'period'       => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'series'       => $this->visitorSeries($from, $to),
            'return_rates' => $this->returnRates($from, $to),
            'cohorts'      => $this->visitorCohorts($from, $to),
        ]);
    }

    private function visitorsAvailable(): bool
    {
        return Schema::hasTable('kpi_sessions')
            && Schema::hasColumn('kpi_sessions', 'cookie_id')
            && Schema::hasColumn('kpi_sessions', 'is_new_visitor')
            && ! config('nova-ai-report.kpi_force_unavailable');
    }

    /* ───────────────────────────── A. clienți ───────────────────────────── */

    /**
     * CTE `c`: comenzile active (necanceled, nesterse) până la `$to`, cu cheia clientului.
     *
     * @return array{0: string, 1: array<int, mixed>}
     */
    private function ordersCte(Carbon $to): array
    {
        $cancelled = DB::table('site_orders_status')
            ->whereNull('deleted_at')
            ->where('slug', 'like', 'anulat%')
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        $bindings     = [$to->toDateTimeString()];
        $statusClause = '';
        if ($cancelled !== []) {
            $statusClause = ' AND (order_status_id IS NULL OR order_status_id NOT IN ('.implode(',', array_fill(0, count($cancelled), '?')).'))';
            array_push($bindings, ...$cancelled);
        }

        $sql = "o AS (
                SELECT id, total_value, created_at,
                    CASE WHEN user_id IS NOT NULL THEN CONCAT('u', user_id)
                         WHEN user_email IS NOT NULL AND TRIM(user_email) <> '' THEN CONCAT('e', LOWER(TRIM(user_email)))
                    END AS ck
                FROM site_orders
                WHERE deleted_at IS NULL AND created_at IS NOT NULL AND created_at <= ?{$statusClause}
            ), c AS (SELECT * FROM o WHERE ck IS NOT NULL), f AS (
                SELECT ck, MIN(created_at) AS first_at FROM c GROUP BY ck
            )";

        return [$sql, $bindings];
    }

    /** @return array<string, float|int|null> */
    private function customerMetrics(Carbon $from, Carbon $to): array
    {
        [$cte, $bindings] = $this->ordersCte($to);

        $groups = DB::select("WITH {$cte}
            SELECT CASE WHEN f.first_at >= ? THEN 'new' ELSE 'returning' END AS grp,
                COUNT(DISTINCT c.ck) AS customers, SUM(c.total_value) AS revenue
            FROM c JOIN f ON f.ck = c.ck
            WHERE c.created_at >= ?
            GROUP BY grp", [...$bindings, $from->toDateTimeString(), $from->toDateTimeString()]);

        $by = collect($groups)->keyBy('grp');

        $repeat = DB::selectOne("WITH {$cte}
            SELECT COUNT(*) AS customers, COALESCE(SUM(n >= 2), 0) AS repeaters
            FROM (SELECT ck, COUNT(*) AS n FROM c GROUP BY ck) t", $bindings);

        $median = DB::selectOne("WITH {$cte},
            r AS (SELECT ck, created_at, ROW_NUMBER() OVER (PARTITION BY ck ORDER BY created_at, id) AS rn FROM c),
            g AS (
                SELECT ck, MIN(CASE WHEN rn = 1 THEN created_at END) AS a, MIN(CASE WHEN rn = 2 THEN created_at END) AS b
                FROM r WHERE rn <= 2 GROUP BY ck HAVING b IS NOT NULL
            ),
            d AS (SELECT DATEDIFF(b, a) AS days, ROW_NUMBER() OVER (ORDER BY DATEDIFF(b, a)) AS k, COUNT(*) OVER () AS n FROM g)
            SELECT AVG(days) AS median_days FROM d WHERE k IN (FLOOR((n + 1) / 2), FLOOR((n + 2) / 2))", $bindings);

        $customers = (int) ($repeat->customers ?? 0);

        return [
            'new_customers'               => (int) ($by['new']->customers ?? 0),
            'returning_customers'         => (int) ($by['returning']->customers ?? 0),
            'new_customers_revenue'       => round((float) ($by['new']->revenue ?? 0), 2),
            'returning_customers_revenue' => round((float) ($by['returning']->revenue ?? 0), 2),
            'repurchase_rate'             => $customers > 0 ? round((int) $repeat->repeaters / $customers * 100, 2) : 0.0,
            'median_days_to_second_order' => $median?->median_days !== null ? round((float) $median->median_days, 1) : null,
        ];
    }

    /** @return array{months: array<int, int>, rows: array<int, array<string, mixed>>} */
    private function customerCohorts(Carbon $to): array
    {
        [$cte, $bindings] = $this->ordersCte($to);
        $start            = $to->copy()->startOfMonth()->subMonths(self::COHORT_MONTHS - 1);
        $lastIndex        = self::COHORT_MONTHS - 1;

        $sizes = DB::select("WITH {$cte}
            SELECT DATE_FORMAT(first_at, '%Y-%m') AS cohort, COUNT(*) AS customers
            FROM f WHERE first_at >= ? GROUP BY cohort ORDER BY cohort", [...$bindings, $start->toDateTimeString()]);

        $cells = DB::select("WITH {$cte}
            SELECT DATE_FORMAT(f.first_at, '%Y-%m') AS cohort,
                TIMESTAMPDIFF(MONTH, DATE_FORMAT(f.first_at, '%Y-%m-01'), DATE_FORMAT(c.created_at, '%Y-%m-01')) AS idx,
                COUNT(DISTINCT c.ck) AS active, SUM(c.total_value) AS revenue
            FROM c JOIN f ON f.ck = c.ck
            WHERE f.first_at >= ?
            GROUP BY cohort, idx", [...$bindings, $start->toDateTimeString()]);

        $grid = [];
        foreach ($cells as $cell) {
            $grid[$cell->cohort][(int) $cell->idx] = ['active' => (int) $cell->active, 'revenue' => (float) $cell->revenue];
        }

        $rows = [];
        foreach ($sizes as $size) {
            $cohortStart = Carbon::createFromFormat('Y-m-d', $size->cohort.'-01')->startOfMonth();
            $reach       = min($lastIndex, (int) $cohortStart->diffInMonths($to->copy()->startOfMonth()));
            $customers   = (int) $size->customers;

            $retention  = [];
            $ltv        = [];
            $cumulative = 0.0;
            for ($i = 0; $i <= $lastIndex; $i++) {
                if ($i > $reach) {
                    $retention[] = null;
                    $ltv[]       = null;

                    continue;
                }
                $cumulative += $grid[$size->cohort][$i]['revenue'] ?? 0.0;
                $retention[] = $i === 0 ? 100.0 : round(($grid[$size->cohort][$i]['active'] ?? 0) / $customers * 100, 1);
                $ltv[]       = round($cumulative / $customers, 2);
            }

            $rows[] = ['cohort' => $size->cohort, 'customers' => $customers, 'retention' => $retention, 'ltv' => $ltv];
        }

        return ['months' => range(0, $lastIndex), 'rows' => $rows];
    }

    /**
     * ID-ul clientului (numele și emailul le adaugă `withCustomerDetails`). Oaspeții n-au ID de client, deci se identifică prin prima lor comandă.
     *
     * @return array<int, array<string, mixed>>
     */
    private function topCustomers(Carbon $to): array
    {
        [$cte, $bindings] = $this->ordersCte($to);

        return collect(DB::select("WITH {$cte}
            SELECT ck, COUNT(*) AS orders, SUM(total_value) AS lifetime_value, MIN(id) AS first_order_id,
                MIN(created_at) AS first_order_at, MAX(created_at) AS last_order_at
            FROM c GROUP BY ck ORDER BY lifetime_value DESC, first_order_id LIMIT ".self::TOP_CUSTOMERS, $bindings))
            ->map(fn (object $row): array => [
                'customer_id'    => str_starts_with($row->ck, 'u') ? (int) substr($row->ck, 1) : null,
                'first_order_id' => (int) $row->first_order_id,
                'orders'         => (int) $row->orders,
                'lifetime_value' => round((float) $row->lifetime_value, 2),
                'first_order_at' => substr((string) $row->first_order_at, 0, 10),
                'last_order_at'  => substr((string) $row->last_order_at, 0, 10),
            ])
            ->all();
    }

    /**
     * Numele și emailul clienților din clasament, doar pentru Super Admin (aceeași regulă ca lista coșurilor abandonate):
     * clientul cu cont din profil (nume, prenume) și din cont (email); oaspetele din facturarea primei comenzi.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, array<string, mixed>>
     */
    private function withCustomerDetails(array $rows, bool $allowed): array
    {
        if (! $allowed || $rows === []) {
            return array_map(fn (array $row): array => $row + ['customer' => null], $rows);
        }

        $userIds  = array_values(array_filter(array_column($rows, 'customer_id')));
        $users    = DB::table('users')->whereIn('id', $userIds)->get(['id', 'name', 'email'])->keyBy('id');
        $profiles = DB::table('users_profile')->whereIn('user_id', $userIds)->get(['user_id', 'first_name', 'last_name'])->keyBy('user_id');
        $orders   = DB::table('site_orders as o')
            ->leftJoin('site_orders_billing as b', 'b.order_id', '=', 'o.id')
            ->whereIn('o.id', array_column($rows, 'first_order_id'))
            ->get(['o.id', 'o.user_email', 'b.first_name', 'b.last_name'])
            ->keyBy('id');

        return array_map(function (array $row) use ($users, $profiles, $orders): array {
            $user    = $row['customer_id'] ? $users->get($row['customer_id']) : null;
            $person  = $row['customer_id'] ? $profiles->get($row['customer_id']) : $orders->get($row['first_order_id']);
            $name    = trim(($person->last_name ?? '').' '.($person->first_name ?? ''));

            return $row + ['customer' => [
                'name'  => $name !== '' ? $name : ($user->name ?? null),
                'email' => $user->email ?? $orders->get($row['first_order_id'])?->user_email,
            ]];
        }, $rows);
    }

    /* ──────────────────────────── B. vizitatori ──────────────────────────── */

    /** @return array<int, array{date: string, new: int, returning: int}> */
    private function visitorSeries(Carbon $from, Carbon $to): array
    {
        [$segmentSql, $segmentBindings] = Segment::current()->sql('', withVisitors: false);

        return collect(DB::select('SELECT d AS date, SUM(is_new) AS new_visitors, COUNT(*) - SUM(is_new) AS returning_visitors FROM (
                SELECT DATE(started_at) AS d, cookie_id, MAX(is_new_visitor) AS is_new
                FROM kpi_sessions
                WHERE cookie_id IS NOT NULL AND started_at BETWEEN ? AND ?'.KpiQuery::internalSql('kpi_sessions').$segmentSql.'
                GROUP BY d, cookie_id
            ) t GROUP BY d ORDER BY d', [$from->toDateTimeString(), $to->toDateTimeString(), ...$segmentBindings]))
            ->map(fn (object $row): array => [
                'date'      => (string) $row->date,
                'new'       => (int) $row->new_visitors,
                'returning' => (int) $row->returning_visitors,
            ])
            ->all();
    }

    /**
     * CTE `f`: vizitatorii a căror prima vizită (sesiune „nouă”) cade în perioadă.
     *
     * @return array{0: string, 1: array<int, string>}
     */
    private function newVisitorsCte(Carbon $from, Carbon $to): array
    {
        [$segmentSql, $segmentBindings] = Segment::current()->sql('', withVisitors: false);

        return ['f AS (
                SELECT cookie_id, MIN(started_at) AS first_at FROM kpi_sessions
                WHERE cookie_id IS NOT NULL AND is_new_visitor = 1 AND started_at <= ?'.KpiQuery::internalSql('kpi_sessions').$segmentSql.'
                GROUP BY cookie_id HAVING first_at >= ?
            )', [$to->toDateTimeString(), ...$segmentBindings, $from->toDateTimeString()]];
    }

    /**
     * Revenire după 1 / 7 / 30 de zile calendaristice; în numitor intră doar vizitatorii la care fereastra s-a încheiat
     * deja în perioadă (altfel rata ar fi subestimată).
     *
     * @return array<int, array{days: int, eligible: int, returned: int, rate: float|null}>
     */
    private function returnRates(Carbon $from, Carbon $to): array
    {
        [$cte, $bindings] = $this->newVisitorsCte($from, $to);
        $end              = $to->toDateString();
        $rates            = [];

        foreach ([1, 7, 30] as $days) {
            $row = DB::selectOne("WITH {$cte}
                SELECT COUNT(*) AS eligible, COALESCE(SUM(EXISTS (
                    SELECT 1 FROM kpi_sessions s WHERE s.cookie_id = f.cookie_id".KpiQuery::internalSql('s')."
                        AND s.started_at <= ? AND DATE(s.started_at) >= DATE(f.first_at) + INTERVAL {$days} DAY
                )), 0) AS returned
                FROM f WHERE DATE(f.first_at) + INTERVAL {$days} DAY <= ?", [...$bindings, $to->toDateTimeString(), $end]);

            $eligible = (int) $row->eligible;
            $rates[]  = [
                'days'     => $days,
                'eligible' => $eligible,
                'returned' => (int) $row->returned,
                'rate'     => $eligible > 0 ? round((int) $row->returned / $eligible * 100, 1) : null,
            ];
        }

        return $rates;
    }

    /** @return array{weeks: array<int, int>, rows: array<int, array<string, mixed>>} */
    private function visitorCohorts(Carbon $from, Carbon $to): array
    {
        [$cte, $bindings] = $this->newVisitorsCte($from, $to);
        $weekOf           = 'DATE_SUB(DATE(%s), INTERVAL WEEKDAY(%s) DAY)';
        $firstWeek        = sprintf($weekOf, 'f.first_at', 'f.first_at');
        $sessionWeek      = sprintf($weekOf, 's.started_at', 's.started_at');

        $sizes = DB::select("WITH {$cte}
            SELECT {$firstWeek} AS cohort, COUNT(*) AS visitors FROM f GROUP BY cohort ORDER BY cohort DESC LIMIT ".self::COHORT_WEEKS, $bindings);

        $cells = DB::select("WITH {$cte}
            SELECT {$firstWeek} AS cohort, DATEDIFF({$sessionWeek}, {$firstWeek}) DIV 7 AS idx, COUNT(DISTINCT f.cookie_id) AS active
            FROM f JOIN kpi_sessions s ON s.cookie_id = f.cookie_id AND s.started_at >= f.first_at AND s.started_at <= ?".KpiQuery::internalSql('s').'
            GROUP BY cohort, idx HAVING idx <= 6', [...$bindings, $to->toDateTimeString()]);

        $grid = [];
        foreach ($cells as $cell) {
            $grid[$cell->cohort][(int) $cell->idx] = (int) $cell->active;
        }

        $currentWeek = $to->copy()->startOfWeek();
        $rows        = [];
        foreach (array_reverse($sizes) as $size) {
            $reach     = (int) floor(Carbon::parse($size->cohort)->startOfDay()->diffInDays($currentWeek) / 7);
            $visitors  = (int) $size->visitors;
            $retention = [];
            for ($i = 0; $i <= 6; $i++) {
                $retention[] = $i > $reach ? null : ($i === 0 ? 100.0 : round(($grid[$size->cohort][$i] ?? 0) / $visitors * 100, 1));
            }
            $rows[] = ['cohort' => (string) $size->cohort, 'visitors' => $visitors, 'retention' => $retention];
        }

        return ['weeks' => range(0, 6), 'rows' => $rows];
    }
}
