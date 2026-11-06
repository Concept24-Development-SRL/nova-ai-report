<?php

namespace Concept24\NovaAiReport\Http\Controllers;

use Carbon\Carbon;
use Concept24\NovaAiReport\Http\Support\DateRangeRequest;
use Concept24\NovaAiReport\Http\Support\KpiQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SearchController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        ['from' => $from, 'to' => $to, 'compare_from' => $compareFrom, 'compare_to' => $compareTo] = DateRangeRequest::parse($request);

        $payload = [
            'period'    => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'compare'   => ['from' => $compareFrom->toDateString(), 'to' => $compareTo->toDateString()],
            'available' => Schema::hasTable('kpi_events'),
        ];

        if (! $payload['available']) {
            return response()->json($payload + [
                'kpis'         => $this->kpis($this->emptyStats(), $this->emptyStats()),
                'top_terms'    => [],
                'zero_results' => [],
                'series'       => [],
            ]);
        }

        $current  = $this->stats($from, $to);
        $previous = $this->stats($compareFrom, $compareTo);

        return response()->json($payload + [
            'kpis'         => $this->kpis($current, $previous),
            'top_terms'    => $this->topTerms($from, $to),
            'zero_results' => $this->zeroResults($from, $to),
            'series'       => $this->series($from, $to),
        ]);
    }

    /** @return array{searches: int, sessions: int, no_results: int, no_results_rate: float, clicked_sessions: int, click_rate: float} */
    private function emptyStats(): array
    {
        return ['searches' => 0, 'sessions' => 0, 'no_results' => 0, 'no_results_rate' => 0.0, 'clicked_sessions' => 0, 'click_rate' => 0.0];
    }

    /** @return array{searches: int, sessions: int, no_results: int, no_results_rate: float, clicked_sessions: int, click_rate: float} */
    private function stats(Carbon $from, Carbon $to): array
    {
        $range = [$from->toDateTimeString(), $to->toDateTimeString()];

        $row = KpiQuery::events(segment: true)
            ->where('event_name', 'search_performed')
            ->whereBetween('created_at', $range)
            ->selectRaw('COUNT(*) AS searches, COUNT(DISTINCT session_id) AS sessions')
            ->first();

        $noResults = (int) KpiQuery::events(segment: true)
            ->where('event_name', 'no_results')
            ->whereBetween('created_at', $range)
            ->count();

        $clicked = (int) KpiQuery::events('c', segment: true)
            ->where('c.event_name', 'search_result_click')
            ->whereBetween('c.created_at', $range)
            ->whereExists(function ($q) use ($range) {
                $q->select(DB::raw(1))->from('kpi_events as s')
                    ->where('s.event_name', 'search_performed')
                    ->whereBetween('s.created_at', $range)
                    ->whereColumn('s.session_id', 'c.session_id');
            })
            ->distinct()
            ->count('c.session_id');

        $searches = (int) ($row->searches ?? 0);
        $sessions = (int) ($row->sessions ?? 0);

        return [
            'searches'         => $searches,
            'sessions'         => $sessions,
            'no_results'       => $noResults,
            'no_results_rate'  => $searches > 0 ? round($noResults / $searches * 100, 2) : 0.0,
            'clicked_sessions' => $clicked,
            'click_rate'       => $sessions > 0 ? round($clicked / $sessions * 100, 2) : 0.0,
        ];
    }

    /**
     * @param  array<string, int|float>  $cur
     * @param  array<string, int|float>  $prev
     * @return array<string, array{current: int|float, previous: int|float, delta_pct: float|null}>
     */
    private function kpis(array $cur, array $prev): array
    {
        $map = ['searches' => 'searches', 'sessions' => 'sessions', 'no_results_rate' => 'no_results_rate', 'click_rate' => 'click_rate'];

        return collect($map)->map(fn ($key) => [
            'current'   => $cur[$key],
            'previous'  => $prev[$key],
            'delta_pct' => DateRangeRequest::delta((float) $cur[$key], (float) $prev[$key]),
        ])->all();
    }

    /** @return array<int, array<string, mixed>> */
    private function topTerms(Carbon $from, Carbon $to): array
    {
        $range = [$from->toDateTimeString(), $to->toDateTimeString()];

        $terms = KpiQuery::events(segment: true)
            ->where('event_name', 'search_performed')
            ->whereNotNull('string_value')
            ->where('string_value', '!=', '')
            ->whereBetween('created_at', $range)
            ->selectRaw('LOWER(TRIM(string_value)) AS term, COUNT(*) AS searches, COUNT(DISTINCT session_id) AS sessions, AVG(numeric_value) AS avg_results')
            ->groupByRaw('LOWER(TRIM(string_value))')
            ->orderByRaw('COUNT(*) DESC')
            ->limit(20)
            ->get();

        if ($terms->isEmpty()) {
            return [];
        }

        $clicks = KpiQuery::events('s', segment: true)
            ->join('kpi_events as c', function ($join) use ($range) {
                $join->on('c.session_id', '=', 's.session_id')
                    ->where('c.event_name', '=', 'search_result_click')
                    ->whereBetween('c.created_at', $range);
            })
            ->where('s.event_name', 'search_performed')
            ->whereBetween('s.created_at', $range)
            ->whereIn(DB::raw('LOWER(TRIM(s.string_value))'), $terms->pluck('term')->all())
            ->selectRaw('LOWER(TRIM(s.string_value)) AS term, COUNT(DISTINCT s.session_id) AS clicked_sessions')
            ->groupByRaw('LOWER(TRIM(s.string_value))')
            ->pluck('clicked_sessions', 'term');

        return $terms->map(function ($row) use ($clicks) {
            $clicked  = (int) ($clicks[$row->term] ?? 0);
            $sessions = (int) $row->sessions;

            return [
                'term'        => $row->term,
                'searches'    => (int) $row->searches,
                'sessions'    => $sessions,
                'clicks'      => $clicked,
                'click_rate'  => $sessions > 0 ? round($clicked / $sessions * 100, 2) : 0.0,
                'avg_results' => $row->avg_results !== null ? round((float) $row->avg_results, 1) : null,
            ];
        })->all();
    }

    /** @return array<int, array{term: string, count: int, last_at: string}> */
    private function zeroResults(Carbon $from, Carbon $to): array
    {
        return KpiQuery::events(segment: true)
            ->where('event_name', 'no_results')
            ->whereNotNull('string_value')
            ->where('string_value', '!=', '')
            ->whereBetween('created_at', [$from->toDateTimeString(), $to->toDateTimeString()])
            ->selectRaw('LOWER(TRIM(string_value)) AS term, COUNT(*) AS cnt, MAX(created_at) AS last_at')
            ->groupByRaw('LOWER(TRIM(string_value))')
            ->orderByRaw('COUNT(*) DESC')
            ->limit(20)
            ->get()
            ->map(fn ($row) => ['term' => $row->term, 'count' => (int) $row->cnt, 'last_at' => (string) $row->last_at])
            ->all();
    }

    /** @return array<int, array{date: string, searches: int, no_results: int}> */
    private function series(Carbon $from, Carbon $to): array
    {
        return KpiQuery::events(segment: true)
            ->whereIn('event_name', ['search_performed', 'no_results'])
            ->whereBetween('created_at', [$from->toDateTimeString(), $to->toDateTimeString()])
            ->selectRaw("DATE(created_at) AS d, SUM(event_name = 'search_performed') AS searches, SUM(event_name = 'no_results') AS no_results")
            ->groupByRaw('DATE(created_at)')
            ->orderBy('d')
            ->get()
            ->map(fn ($row) => ['date' => (string) $row->d, 'searches' => (int) $row->searches, 'no_results' => (int) $row->no_results])
            ->all();
    }
}
