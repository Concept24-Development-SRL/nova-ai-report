<?php

namespace Concept24\NovaAiReport\Http\Controllers;

use App\Modules\Kpi\Models\KpiDailyEvent;
use Carbon\Carbon;
use Concept24\NovaAiReport\Http\Support\DateRangeRequest;
use Concept24\NovaAiReport\Http\Support\KpiQuery;
use Concept24\NovaAiReport\Http\Support\ProductNames;
use Concept24\NovaAiReport\Http\Support\Segment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Evenimentele din perioadă (ca „Engagement → Events” din GA). Fără segment: numărul și sesiunile vin din rollup-ul
 * `kpi_daily_events`; utilizatorii distincți (nu se pot aduna pe zile) dintr-o singură interogare pe `kpi_events`,
 * ținută în cache `nova-ai-report.cache_ttl`. Cu un segment activ rollup-ul nu are dimensiunile, deci totul vine din
 * `kpi_events` (tot cu cache).
 */
class EventsController extends Controller
{
    private const MAX_PLOT = 10;

    private const DEFAULT_PLOT = 5;

    /** Cea mai lungă perioadă (zile) pentru care se calculează utilizatorii distincți. */
    private const USERS_MAX_DAYS = 92;

    /** De câte ori s-a întâmplat evenimentul: `purchase` are un rând pe fiecare linie a comenzii, deci se numără comenzile. */
    private const TIMES = "IF(MAX(event_name) = 'purchase', COUNT(DISTINCT order_id), COUNT(*))";

    private const TIMES_E = "IF(MAX(e.event_name) = 'purchase', COUNT(DISTINCT e.order_id), COUNT(*))";

    public function show(Request $request): JsonResponse
    {
        ['from' => $from, 'to' => $to, 'compare_from' => $compareFrom, 'compare_to' => $compareTo] = DateRangeRequest::parse($request);

        $segmented = Segment::current()->active();
        /* Utilizatorii distincți cer COUNT(DISTINCT cookie_id) pe tot intervalul din kpi_events (milioane de rânduri pe luni
           întregi, fără index acoperitor): îi calculăm doar pe perioade de cel mult 3 luni, altfel coloana arată „—”. */
        $withUsers = DateRangeRequest::days($from, $to) <= self::USERS_MAX_DAYS;
        $current   = $this->totals($from, $to, $segmented, $withUsers);
        $previous  = $this->totals($compareFrom, $compareTo, $segmented, false);
        $users     = $segmented ? $current : ($withUsers ? $this->totals($from, $to, true, true) : collect());

        $events = $current->map(function (array $row, string $name) use ($previous, $users, $withUsers): array {
            $before = $previous[$name]['occurrences'] ?? 0;
            $unique = $withUsers ? (int) ($users[$name]['users'] ?? 0) : null;

            return [
                'event_name'           => $name,
                'event_domain'         => $row['event_domain'],
                'occurrences'          => $row['occurrences'],
                'previous_occurrences' => $before,
                'delta_pct'            => DateRangeRequest::delta($row['occurrences'], $before),
                'sessions'             => $row['sessions'],
                'users'                => $unique,
                'per_user'             => $unique ? round($row['occurrences'] / $unique, 2) : null,
            ];
        })->sortByDesc('occurrences')->values();

        $totalNow  = (int) $current->sum('occurrences');
        $totalPrev = (int) $previous->sum('occurrences');

        $plot = collect((array) $request->input('plot', []))->map(fn ($p): string => (string) $p)->filter(fn (string $p): bool => $this->validName($p))->unique()->take(self::MAX_PLOT)->values()->all();
        $plot = $plot !== [] ? $plot : $events->take(self::DEFAULT_PLOT)->pluck('event_name')->all();

        return response()->json([
            'period'          => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'compare'         => ['from' => $compareFrom->toDateString(), 'to' => $compareTo->toDateString()],
            'segmented'       => $segmented,
            'users_available' => $withUsers,
            'calculated_at'   => $segmented ? null : $this->calculatedAt($to),
            'kpis'            => [
                'total_events' => ['current' => $totalNow, 'previous' => $totalPrev, 'delta_pct' => DateRangeRequest::delta($totalNow, $totalPrev)],
                'event_types'  => ['current' => $current->count(), 'previous' => $previous->count(), 'delta_pct' => DateRangeRequest::delta($current->count(), $previous->count())],
            ],
            'events'    => $events->all(),
        ] + $this->series($from, $to, $plot, $segmented));
    }

    /** Evoluția zilnică (Total + evenimentele bifate) fără a reîncărca tabelul: `names[]=…`. */
    public function plot(Request $request): JsonResponse
    {
        ['from' => $from, 'to' => $to] = DateRangeRequest::parse($request);

        $names = collect((array) $request->input('names', []))->map(fn ($p): string => (string) $p)->filter(fn (string $p): bool => $this->validName($p))->unique()->take(self::MAX_PLOT)->values()->all();

        return response()->json($this->series($from, $to, $names, Segment::current()->active()));
    }

    public function detail(Request $request): JsonResponse
    {
        ['from' => $from, 'to' => $to] = DateRangeRequest::parse($request);

        $name = (string) $request->input('event', '');
        abort_unless($this->validName($name), 422);

        $range  = [$from->format('Y-m-d H:i:s'), $to->format('Y-m-d H:i:s.v')];
        $events = fn () => KpiQuery::events(segment: true)->where('event_name', $name)->whereBetween('created_at', $range);

        $byDay = $events()->selectRaw('DATE(created_at) AS day, '.self::TIMES.' AS occurrences, COUNT(DISTINCT session_id) AS sessions')->groupBy('day')->get()->keyBy('day');
        $daily = [];
        for ($day = $from->copy()->startOfDay(); $day->lte($to); $day->addDay()) {
            $key     = $day->toDateString();
            $daily[] = ['date' => $key, 'occurrences' => (int) ($byDay[$key]->occurrences ?? 0), 'sessions' => (int) ($byDay[$key]->sessions ?? 0)];
        }

        $products = $events()->whereNotNull('product_id')->selectRaw('product_id, '.self::TIMES.' AS occurrences')->groupBy('product_id')->orderByDesc('occurrences')->limit(10)->get();
        $names    = ProductNames::for($products->pluck('product_id')->all());

        return response()->json([
            'period'     => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'event_name' => $name,
            'series'     => $daily,
            'page_types' => $events()->selectRaw("COALESCE(page_type, '(unknown)') AS page_type, ".self::TIMES.' AS occurrences')->groupBy('page_type')->orderByDesc('occurrences')->limit(10)->get()
                ->map(fn ($r): array => ['page_type' => $r->page_type, 'occurrences' => (int) $r->occurrences])->all(),
            'sources'    => KpiQuery::events('e', segment: true)->leftJoin('kpi_sessions AS s', 's.session_id', '=', 'e.session_id')
                ->where('e.event_name', $name)->whereBetween('e.created_at', $range)
                ->selectRaw("COALESCE(NULLIF(s.source, ''), ?) AS source, COALESCE(NULLIF(s.medium, ''), ?) AS medium, ".self::TIMES_E.' AS occurrences', [Segment::DIRECT, Segment::NONE])
                ->groupBy('source', 'medium')->orderByDesc('occurrences')->limit(10)->get()
                ->map(fn ($r): array => ['source' => $r->source, 'medium' => $r->medium, 'occurrences' => (int) $r->occurrences])->all(),
            'products'   => $products->map(fn ($r): array => ['product_id' => (int) $r->product_id, 'product_name' => $names[$r->product_id] ?? null, 'occurrences' => (int) $r->occurrences])->all(),
        ]);
    }

    /** Ora la care s-au calculat totalurile zilei curente (rulează din oră în oră); null când perioada nu include ziua curentă. */
    private function calculatedAt(Carbon $to): ?string
    {
        if (! $to->isToday()) {
            return null;
        }

        $at = KpiDailyEvent::query()->where('date', $to->toDateString())->max('updated_at');

        return $at !== null ? Carbon::parse($at)->format('H:i') : null;
    }

    private function validName(string $name): bool
    {
        return preg_match('/^[a-z0-9_]{1,80}$/', $name) === 1;
    }

    /**
     * Totalurile pe eveniment pentru o perioadă, indexate după nume: `occurrences`, `sessions`, `users`, `event_domain`.
     * Din rollup (fără segment) sau din `kpi_events`; interogarea brută se ține în cache.
     *
     * @return Collection<string, array<string, mixed>>
     */
    private function totals(Carbon $from, Carbon $to, bool $raw, bool $withUsers = true): Collection
    {
        if (! $raw) {
            return KpiDailyEvent::query()->whereBetween('date', [$from->toDateString(), $to->toDateString()])
                ->selectRaw('event_name, MAX(event_domain) AS event_domain, SUM(occurrences) AS occurrences, SUM(sessions) AS sessions')
                ->groupBy('event_name')->get()
                ->mapWithKeys(fn ($r): array => [$r->event_name => ['event_domain' => $r->event_domain, 'occurrences' => (int) $r->occurrences, 'sessions' => (int) $r->sessions, 'users' => 0]]);
        }

        $segment = Segment::current();
        $key     = 'nar:events:'.md5(implode('|', [$from->toDateString(), $to->toDateString(), $segment->device, $segment->visitors, $segment->source, $segment->medium, (int) config('kpi.exclude_internal', true), (int) $withUsers]));

        return Cache::remember($key, (int) config('nova-ai-report.cache_ttl', 300), fn (): Collection => KpiQuery::events(segment: true)
            ->whereBetween('created_at', [$from->format('Y-m-d H:i:s'), $to->format('Y-m-d H:i:s.v')])
            ->selectRaw('event_name, MAX(event_domain) AS event_domain, '.self::TIMES.' AS occurrences, COUNT(DISTINCT session_id) AS sessions'.($withUsers ? ', COUNT(DISTINCT cookie_id) AS users' : ', 0 AS users'))
            ->groupBy('event_name')->get()
            ->mapWithKeys(fn ($r): array => [$r->event_name => ['event_domain' => $r->event_domain, 'occurrences' => (int) $r->occurrences, 'sessions' => (int) $r->sessions, 'users' => (int) $r->users]]));
    }

    /**
     * Seria zilnică: linia Total + câte o linie pe eveniment (`p0`, `p1`…), zilele fără date cu 0.
     *
     * @param  list<string>  $names
     * @return array{series: list<array<string, mixed>>, plot: list<array{key: string, event_name: string}>}
     */
    private function series(Carbon $from, Carbon $to, array $names, bool $raw): array
    {
        if ($raw) {
            $rows = KpiQuery::events(segment: true)->whereBetween('created_at', [$from->format('Y-m-d H:i:s'), $to->format('Y-m-d H:i:s.v')])
                ->selectRaw('DATE(created_at) AS day, event_name, '.self::TIMES.' AS n')->groupBy('day', 'event_name')->get();
        } else {
            $rows = KpiDailyEvent::query()->whereBetween('date', [$from->toDateString(), $to->toDateString()])
                ->selectRaw('date AS day, event_name, occurrences AS n')->get();
        }

        $by = [];
        foreach ($rows as $row) {
            $by[substr((string) $row->day, 0, 10)][$row->event_name] = (int) $row->n;
        }

        $plot = [];
        foreach ($names as $i => $name) {
            $plot[] = ['key' => 'p'.$i, 'event_name' => $name];
        }

        $series = [];
        for ($day = $from->copy()->startOfDay(); $day->lte($to); $day->addDay()) {
            $date = $day->toDateString();
            $row  = ['date' => $date, 'total' => array_sum($by[$date] ?? [])];
            foreach ($plot as $line) {
                $row[$line['key']] = $by[$date][$line['event_name']] ?? 0;
            }
            $series[] = $row;
        }

        return ['series' => $series, 'plot' => $plot];
    }
}
