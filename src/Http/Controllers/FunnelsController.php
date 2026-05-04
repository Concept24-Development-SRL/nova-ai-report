<?php

namespace Concept24\NovaAiReport\Http\Controllers;

use App\Modules\Kpi\Models\KpiDailyFunnel;
use Concept24\NovaAiReport\Http\Support\DateRangeRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class FunnelsController extends Controller
{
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
        ]);
    }

    /**
     * Aggregate funnel data for a date range.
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
