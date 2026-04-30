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

        $current = $this->aggregateFunnels($from->toDateString(), $to->toDateString());
        $compare = $this->aggregateFunnels($compareFrom->toDateString(), $compareTo->toDateString());

        $funnels = $this->mergeWithComparison($current, $compare);

        return response()->json([
            'period'          => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'compare'         => ['from' => $compareFrom->toDateString(), 'to' => $compareTo->toDateString()],
            'funnels'         => $funnels,
            'compare_funnels' => $compare,
        ]);
    }

    /**
     * Aggregate funnel data for a date range, attaching translated labels.
     *
     * @return array<int, array{funnel_name: string, funnel_label: string, steps: array<int, array{step_order: int, step_name: string, step_label: string, entered: int, completed: int, drop_off_rate: float}>}>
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
                'step_label'    => $this->translateStep($row->step_name),
                'entered'       => $totalEntered,
                'completed'     => $totalCompleted,
                'drop_off_rate' => $dropOffRate,
            ];
        }

        return array_values(array_map(
            fn (string $funnelName, array $steps) => [
                'funnel_name'  => $funnelName,
                'funnel_label' => $this->translateFunnel($funnelName),
                'steps'        => $steps,
            ],
            array_keys($grouped),
            $grouped
        ));
    }

    /**
     * Add `pop_delta` (period-over-period change in `entered`) to each step
     * by zipping the current and compare datasets on funnel_name + step_order.
     *
     * @param  array<int, array<string, mixed>>  $current
     * @param  array<int, array<string, mixed>>  $compare
     * @return array<int, array<string, mixed>>
     */
    private function mergeWithComparison(array $current, array $compare): array
    {
        $compareIndex = [];
        foreach ($compare as $funnel) {
            foreach ($funnel['steps'] as $step) {
                $compareIndex[$funnel['funnel_name']][$step['step_order']] = $step['entered'];
            }
        }

        return array_map(function (array $funnel) use ($compareIndex) {
            $funnel['steps'] = array_map(function (array $step) use ($funnel, $compareIndex) {
                $previous = $compareIndex[$funnel['funnel_name']][$step['step_order']] ?? null;

                $step['pop_delta'] = ($previous !== null && $previous > 0)
                    ? round(($step['entered'] - $previous) / $previous, 4)
                    : null;

                return $step;
            }, $funnel['steps']);

            return $funnel;
        }, $current);
    }

    private function translateFunnel(string $name): string
    {
        $key   = 'nova-ai-report::funnels.funnels.'.$name;
        $value = __($key);

        return $value === $key ? $name : $value;
    }

    private function translateStep(string $name): string
    {
        $key   = 'nova-ai-report::funnels.steps.'.$name;
        $value = __($key);

        return $value === $key ? $name : $value;
    }
}
