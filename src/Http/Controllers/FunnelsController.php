<?php

namespace Concept24\NovaAiReport\Http\Controllers;

use App\Modules\Kpi\Models\KpiDailyFunnel;
use Carbon\Carbon;
use Concept24\NovaAiReport\Http\Support\DateRangeRequest;
use Concept24\NovaAiReport\Http\Support\KpiQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class FunnelsController extends Controller
{
    private const TOP_ERRORS = 15;

    public function show(Request $request): JsonResponse
    {
        ['from' => $from, 'to' => $to, 'compare_from' => $compareFrom, 'compare_to' => $compareTo] = DateRangeRequest::parse($request);

        $funnels = $this->aggregateFunnels($from->toDateString(), $to->toDateString());
        $compare = $this->aggregateFunnels($compareFrom->toDateString(), $compareTo->toDateString());

        return response()->json([
            'period'          => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'compare'         => ['from' => $compareFrom->toDateString(), 'to' => $compareTo->toDateString()],
            'funnels'         => $funnels,
            'compare_funnels' => $compare,
            'checkout_errors' => $this->checkoutErrors($from, $to),
        ]);
    }

    /**
     * Unde se blochează clienții: motivele din `checkout_error` (etapă + câmp + motiv), cu numărul de încercări și de
     * vizite afectate. Totul se calculează în SQL (interval pe `created_at`, indexul `event_name, created_at`, câmpurile
     * desfăcute cu JSON_TABLE), fără să citim rândurile brute în PHP.
     *
     * @return array{attempts: int, visits: int, rows: array<int, array{stage: string, field: string|null, reason: string|null, attempts: int, visits: int}>}|null
     */
    private function checkoutErrors(Carbon $from, Carbon $to): ?array
    {
        if (! Schema::hasTable('kpi_events')) {
            return null;
        }

        $bindings = [$from->copy()->startOfDay()->format('Y-m-d H:i:s.v'), $to->copy()->endOfDay()->format('Y-m-d H:i:s.v')];
        $where    = "e.event_name = 'checkout_error' AND e.source = 'backend' AND e.created_at BETWEEN ? AND ?".KpiQuery::internalSql('e');
        $visit    = "COALESCE(e.session_id, CONCAT('event-', e.id))";

        $totals = DB::selectOne("SELECT COUNT(*) AS attempts, COUNT(DISTINCT {$visit}) AS visits FROM kpi_events e WHERE {$where}", $bindings);

        $rows = DB::select("
            SELECT stage, field, reason, COUNT(*) AS attempts, COUNT(DISTINCT visit) AS visits
            FROM (
                SELECT jt.stage, jt.field,
                       COALESCE(JSON_UNQUOTE(JSON_EXTRACT(jt.rules, CONCAT('\$.\"', jt.field, '\"'))), jt.reason) AS reason,
                       {$visit} AS visit
                FROM kpi_events e,
                     JSON_TABLE(e.params, '\$' COLUMNS (
                         stage VARCHAR(30) PATH '\$.stage' DEFAULT '\"other\"' ON EMPTY,
                         reason VARCHAR(120) PATH '\$.reason',
                         rules JSON PATH '\$.rules',
                         NESTED PATH '\$.fields[*]' COLUMNS (field VARCHAR(80) PATH '\$')
                     )) AS jt
                WHERE {$where}
            ) x
            GROUP BY stage, field, reason
            ORDER BY attempts DESC, visits DESC
            LIMIT ".self::TOP_ERRORS, $bindings);

        return [
            'attempts' => (int) $totals->attempts,
            'visits'   => (int) $totals->visits,
            'rows'     => array_map(fn (object $row): array => ['stage' => (string) $row->stage, 'field' => $row->field, 'reason' => $row->reason, 'attempts' => (int) $row->attempts, 'visits' => (int) $row->visits], $rows),
        ];
    }

    /**
     * Aggregate funnel data for a date range.
     *
     * Funnels come in the order of `nova-ai-report.funnels.order` (unknown ones last, alphabetically).
     *
     * Groups by funnel_name + step_order + step_name, summing entered/completed
     * and recomputing drop_off_rate as weighted average.
     *
     * @return array<int, array{funnel_name: string, steps: array<int, array{step_order: int, step_name: string, entered: int, completed: int, drop_off_rate: float}>}>
     */
    private function aggregateFunnels(string $from, string $to): array
    {
        $rows = KpiDailyFunnel::query()
            ->whereBetween('date', [$from, $to])
            ->selectRaw('
                funnel_name,
                step_order,
                step_name,
                SUM(entered)   AS total_entered,
                SUM(completed) AS total_completed
            ')
            ->groupBy('funnel_name', 'step_order', 'step_name')
            ->orderBy('funnel_name')
            ->orderBy('step_order')
            ->get();

        // Group by funnel_name
        $grouped = [];
        foreach ($rows as $row) {
            $totalEntered   = (int) $row->total_entered;
            $totalCompleted = (int) $row->total_completed;
            $dropOffRate    = $totalEntered > 0
                ? round(($totalEntered - $totalCompleted) / $totalEntered, 4)
                : 0.0;

            $grouped[$row->funnel_name][] = [
                'step_order'    => (int) $row->step_order,
                'step_name'     => $row->step_name,
                'entered'       => $totalEntered,
                'completed'     => $totalCompleted,
                'drop_off_rate' => $dropOffRate,
            ];
        }

        $order = array_flip(array_values((array) config('nova-ai-report.funnels.order', [])));
        uksort($grouped, fn (string $a, string $b): int => [$order[$a] ?? PHP_INT_MAX, $a] <=> [$order[$b] ?? PHP_INT_MAX, $b]);

        return array_values(array_map(
            fn (string $funnelName, array $steps) => [
                'funnel_name' => $funnelName,
                'steps'       => $steps,
            ],
            array_keys($grouped),
            $grouped
        ));
    }
}
