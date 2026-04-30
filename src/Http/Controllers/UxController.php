<?php

namespace Concept24\NovaAiReport\Http\Controllers;

use App\Modules\Kpi\Models\KpiDailyUx;
use Concept24\NovaAiReport\Http\Support\DateRangeRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class UxController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        ['from' => $from, 'to' => $to, 'compare_from' => $compareFrom, 'compare_to' => $compareTo] = DateRangeRequest::parse($request);

        $current  = $this->aggregatePeriod($from->toDateString(), $to->toDateString());
        $previous = $this->aggregatePeriod($compareFrom->toDateString(), $compareTo->toDateString());

        $curEvents    = (int) ($current->total_events ?? 0);
        $curSessions  = (int) ($current->total_unique_sessions ?? 0);
        $prevEvents   = (int) ($previous->total_events ?? 0);
        $prevSessions = (int) ($previous->total_unique_sessions ?? 0);

        // scroll_depth_reached_pct: sessions that reached 75%+ scroll
        // Best-effort: find scroll_depth events with avg_value >= 75
        $scrollRow = KpiDailyUx::query()
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->where('event_name', 'scroll_depth')
            ->where('avg_value', '>=', 75)
            ->selectRaw('SUM(unique_sessions) AS sessions_75plus')
            ->first();

        $scrollDepthPct = $curSessions > 0
            ? round((int) ($scrollRow->sessions_75plus ?? 0) / $curSessions * 100, 2)
            : 0.0;

        // rage_clicks: sum occurrences of rage_click events
        $rageClicks = (int) KpiDailyUx::query()
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->where('event_name', 'rage_click')
            ->sum('occurrences');

        // menu_opens: sum occurrences of menu_open events
        $menuOpens = (int) KpiDailyUx::query()
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->where('event_name', 'menu_open')
            ->sum('occurrences');

        $series = KpiDailyUx::query()
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->selectRaw('date, SUM(occurrences) AS total_events, SUM(unique_sessions) AS unique_sessions')
            ->groupBy('date')
            ->orderBy('date')
            ->get()
            ->map(fn ($row) => [
                'date'            => $row->date instanceof \DateTimeInterface ? $row->date->format('Y-m-d') : $row->date,
                'total_events'    => (int) $row->total_events,
                'unique_sessions' => (int) $row->unique_sessions,
            ])
            ->values()
            ->all();

        $breakdownEvents = KpiDailyUx::query()
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->selectRaw('event_name, SUM(occurrences) AS occurrences, SUM(unique_sessions) AS unique_sessions')
            ->groupBy('event_name')
            ->orderByRaw('SUM(occurrences) DESC')
            ->limit(10)
            ->get()
            ->map(fn ($row) => [
                'event_name'      => $row->event_name,
                'occurrences'     => (int) $row->occurrences,
                'unique_sessions' => (int) $row->unique_sessions,
            ])
            ->values()
            ->all();

        $breakdownPageTypes = KpiDailyUx::query()
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->selectRaw('page_type, SUM(occurrences) AS occurrences, SUM(unique_sessions) AS unique_sessions')
            ->groupBy('page_type')
            ->orderByRaw('SUM(occurrences) DESC')
            ->get()
            ->map(fn ($row) => [
                'page_type'       => $row->page_type,
                'occurrences'     => (int) $row->occurrences,
                'unique_sessions' => (int) $row->unique_sessions,
            ])
            ->values()
            ->all();

        return response()->json([
            'period'  => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'compare' => ['from' => $compareFrom->toDateString(), 'to' => $compareTo->toDateString()],
            'kpis'    => [
                'total_events'             => ['current' => $curEvents,   'previous' => $prevEvents,   'delta_pct' => DateRangeRequest::delta($curEvents, $prevEvents)],
                'unique_sessions'          => ['current' => $curSessions, 'previous' => $prevSessions, 'delta_pct' => DateRangeRequest::delta($curSessions, $prevSessions)],
                'scroll_depth_reached_pct' => $scrollDepthPct,
                'rage_clicks'              => $rageClicks,
                'menu_opens'               => $menuOpens,
            ],
            'series'               => $series,
            'breakdown_events'     => $breakdownEvents,
            'breakdown_page_types' => $breakdownPageTypes,
        ]);
    }

    private function aggregatePeriod(string $from, string $to): object
    {
        return KpiDailyUx::query()
            ->whereBetween('date', [$from, $to])
            ->selectRaw('
                SUM(occurrences)     AS total_events,
                SUM(unique_sessions) AS total_unique_sessions
            ')
            ->first() ?? (object) [];
    }
}
