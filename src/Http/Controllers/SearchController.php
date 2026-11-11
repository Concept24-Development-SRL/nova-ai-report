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
                'kpis'           => $this->kpis($this->emptyStats(), $this->emptyStats()),
                'top_terms'      => [],
                'zero_results'   => [],
                'series'         => [],
                'reformulations' => $this->emptyReformulations(),
            ]);
        }

        $current  = $this->stats($from, $to);
        $previous = $this->stats($compareFrom, $compareTo);

        return response()->json($payload + [
            'kpis'           => $this->kpis($current, $previous),
            'top_terms'      => $this->topTerms($from, $to),
            'zero_results'   => $this->zeroResults($from, $to),
            'series'         => $this->series($from, $to),
            'reformulations' => $this->reformulations($from, $to, $compareFrom, $compareTo),
        ]);
    }

    /** O căutare urmată de alta în cel mult atâtea secunde (în aceeași vizită) e o reformulare. */
    private const REFORMULATION_SECONDS = 300;

    /** @return array<string, mixed> */
    private function emptyReformulations(): array
    {
        return ['visits_with_search' => 0, 'visits_reformulated' => 0, 'rate' => 0.0, 'previous_rate' => 0.0, 'delta_pct' => null, 'reformulations' => 0, 'clicked' => 0, 'clicked_rate' => 0.0, 'top_pairs' => []];
    }

    /**
     * „Căutări reformulate”, calculat din `search_performed` (fără eveniment nou): în aceeași vizită, o căutare urmată în cel mult
     * 5 minute de alt termen. Extinderea aceluiași cuvânt (a continua să scrii: „pan” → „pantal”) nu se numără. Un clic pe un
     * rezultat după căutarea nouă (până la următoarea căutare, sau 30 de minute) înseamnă că reformularea a dus la un rezultat.
     *
     * @return array<string, mixed>
     */
    private function reformulations(Carbon $from, Carbon $to, Carbon $compareFrom, Carbon $compareTo): array
    {
        $current  = $this->reformulationStats($from, $to, true);
        $previous = $this->reformulationStats($compareFrom, $compareTo, false);

        return $current + [
            'previous_rate' => $previous['rate'],
            'delta_pct'     => DateRangeRequest::delta($current['rate'], $previous['rate']),
        ];
    }

    /** @return array<string, mixed> */
    private function reformulationStats(Carbon $from, Carbon $to, bool $withPairs): array
    {
        $range = [$from->toDateTimeString(), $to->toDateTimeString()];

        $searches = KpiQuery::events(segment: true)
            ->where('event_name', 'search_performed')
            ->whereBetween('created_at', $range)
            ->whereNotNull('session_id')
            ->whereNotNull('string_value')
            ->where('string_value', '!=', '')
            ->selectRaw('id, session_id, created_at, LOWER(TRIM(string_value)) AS term');

        $windowed = DB::query()->fromSub($searches, 'q')->selectRaw(
            'session_id, term, created_at,
             LEAD(term) OVER (PARTITION BY session_id ORDER BY created_at, id) AS next_term,
             LEAD(created_at) OVER (PARTITION BY session_id ORDER BY created_at, id) AS next_at,
             LEAD(created_at, 2) OVER (PARTITION BY session_id ORDER BY created_at, id) AS next2_at'
        );

        $pairs = DB::query()->fromSub($windowed, 'p')
            ->whereNotNull('next_term')
            ->whereColumn('next_term', '!=', 'term')
            ->whereRaw('TIMESTAMPDIFF(SECOND, created_at, next_at) <= ?', [self::REFORMULATION_SECONDS])
            ->whereRaw('LEFT(next_term, CHAR_LENGTH(term)) <> term')
            ->whereRaw('LEFT(term, CHAR_LENGTH(next_term)) <> next_term')
            ->selectRaw(
                "session_id, term, next_term,
                 EXISTS (SELECT 1 FROM kpi_events c WHERE c.session_id = p.session_id AND c.event_name = 'search_result_click'
                         AND c.created_at BETWEEN p.next_at AND COALESCE(p.next2_at, DATE_ADD(p.next_at, INTERVAL 30 MINUTE))) AS clicked"
            );

        $totals = DB::query()->fromSub($pairs, 'r')->selectRaw('COUNT(*) AS reformulations, COUNT(DISTINCT session_id) AS visits, COALESCE(SUM(clicked), 0) AS clicked')->first();

        $visitsWithSearch = (int) KpiQuery::events(segment: true)
            ->where('event_name', 'search_performed')
            ->whereBetween('created_at', $range)
            ->distinct()
            ->count('session_id');

        $reformulations = (int) ($totals->reformulations ?? 0);
        $reformulated   = (int) ($totals->visits ?? 0);
        $clicked        = (int) ($totals->clicked ?? 0);

        $top = $withPairs && $reformulations > 0
            ? DB::query()->fromSub($pairs, 'r')
                ->selectRaw('term, next_term, COUNT(*) AS cnt, SUM(clicked) AS clicked')
                ->groupBy('term', 'next_term')
                ->orderByRaw('COUNT(*) DESC')
                ->limit(10)
                ->get()
                ->map(fn ($row) => ['term' => $row->term, 'next_term' => $row->next_term, 'count' => (int) $row->cnt, 'clicked' => (int) $row->clicked])
                ->all()
            : [];

        return [
            'visits_with_search'  => $visitsWithSearch,
            'visits_reformulated' => $reformulated,
            'rate'                => $visitsWithSearch > 0 ? round($reformulated / $visitsWithSearch * 100, 2) : 0.0,
            'reformulations'      => $reformulations,
            'clicked'             => $clicked,
            'clicked_rate'        => $reformulations > 0 ? round($clicked / $reformulations * 100, 2) : 0.0,
            'top_pairs'           => $top,
        ];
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
