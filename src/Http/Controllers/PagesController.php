<?php

namespace Concept24\NovaAiReport\Http\Controllers;

use App\Modules\Kpi\Aggregators\PageAggregator;
use Carbon\Carbon;
use Concept24\NovaAiReport\Http\Support\BandDetails;
use Concept24\NovaAiReport\Http\Support\DateRangeRequest;
use Concept24\NovaAiReport\Http\Support\KpiQuery;
use Concept24\NovaAiReport\Http\Support\PageTitles;
use Concept24\NovaAiReport\Http\Support\ProductNames;
use Concept24\NovaAiReport\Http\Support\Segment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Vizualizări pe pagină (titlu + cale) și detaliul unei pagini, pe `kpi_events` / `kpi_sessions`.
 * Pagina = `kpi_events.page_url` (calea); titlul = ultimul `string_value` al `page_view`-urilor căii.
 */
class PagesController extends Controller
{
    private const PER_PAGE = 25;

    private const DEFAULT_PLOT = 5;

    private const MAX_PLOT = 10;

    /** Titlul cel mai recent al căii în intervalul din rollup. */
    private const TITLE = "SUBSTRING_INDEX(GROUP_CONCAT(title ORDER BY date DESC SEPARATOR '|||'), '|||', 1)";

    /**
     * Coloanele sortabile ale tabelului → expresia SQL (agregată pe perioadă). Utilizatorii se însumează pe zile
     * (un vizitator care revine în zile diferite se numără de fiecare dată), de aceea ratele pe utilizator sunt orientative.
     *
     * @var array<string, string>
     */
    private const COLUMNS = [
        'views'              => 'SUM(views)',
        'users'              => 'SUM(users)',
        'new_users'          => 'SUM(new_users)',
        'engagement_seconds' => 'SUM(engagement_seconds)',
        'views_per_user'     => 'SUM(views) / NULLIF(SUM(users), 0)',
        'avg_engagement'     => 'SUM(engagement_seconds) / NULLIF(SUM(users), 0)',
        'scroll_75'          => 'SUM(scroll_75) / NULLIF(SUM(views), 0) * 100',
        'clicks'             => 'SUM(clicks)',
        'key_events'         => 'SUM(key_events)',
        'sessions'           => 'SUM(sessions)',
        'entrances'          => 'SUM(entrances)',
        'bounce_rate'        => 'SUM(bounces) / NULLIF(SUM(entrances), 0) * 100',
        'key_event_rate'     => 'SUM(key_events) / NULLIF(SUM(sessions), 0) * 100',
        'purchases'          => 'SUM(purchases)',
        'revenue'            => 'SUM(revenue)',
    ];

    /** Coloanele derivate din utilizatori nu se sortează: utilizatorii distincți se calculează doar pentru rândurile afișate. */
    private const UNSORTABLE = ['users', 'views_per_user', 'avg_engagement'];

    public function index(Request $request): JsonResponse
    {
        ['from' => $from, 'to' => $to, 'compare_from' => $compareFrom, 'compare_to' => $compareTo] = DateRangeRequest::parse($request);

        $entrances = $request->input('mode') === 'entrances';
        $sort      = array_key_exists((string) $request->input('sort'), self::COLUMNS) && ! in_array($request->input('sort'), self::UNSORTABLE, true) ? (string) $request->input('sort') : ($entrances ? 'entrances' : 'views');
        $direction = $request->input('dir') === 'asc' ? 'asc' : 'desc';
        $page      = max(1, (int) $request->input('page', 1));
        $perPage   = min(100, max(5, (int) $request->input('per_page', self::PER_PAGE)));
        $search    = trim((string) $request->input('search', ''));

        if (Segment::current()->active()) {
            return $this->segmentedIndex($request, [$from, $to, $compareFrom, $compareTo], $entrances, $sort, $direction, $page, $perPage, $search);
        }

        $query = fn () => $this->rollup($from, $to)
            ->selectRaw('page_url, '.self::TITLE.' AS page_title')
            ->groupBy('page_url')
            ->when($entrances, fn ($q) => $q->havingRaw('SUM(entrances) > 0'))
            ->when($search !== '', function ($q) use ($search) {
                $like = '%'.addcslashes($search, '%_\\').'%';

                $q->havingRaw('(page_url LIKE ? OR '.self::TITLE.' LIKE ?)', [$like, $like]);
            });

        $metrics = collect(self::COLUMNS)->map(fn (string $sql, string $key): string => "{$sql} AS m_{$key}")->implode(', ');
        $total   = (int) DB::query()->fromSub($query(), 'c')->count();
        $rows    = $query()->addSelect(DB::raw($metrics))
            ->orderByRaw('m_'.$sort.' '.$direction.', page_url ASC')
            ->forPage($page, $perPage)->get()
            ->map(fn ($row): array => $this->row($row))->all();
        $rows    = $this->withDistinctUsers($rows, $from, $to);

        $totals   = $this->totals($from, $to);
        $previous = $this->totals($compareFrom, $compareTo);
        $kpis     = [];
        foreach ($totals as $key => $value) {
            $kpis[$key] = ['current' => $value, 'previous' => $previous[$key], 'delta_pct' => DateRangeRequest::delta($value, $previous[$key])];
        }

        $plotPaths = $this->plotPaths($request, $query, $metrics, $sort, $direction, $page === 1 ? array_column($rows, 'page_url') : null);

        return response()->json([
            'period'     => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'compare'    => ['from' => $compareFrom->toDateString(), 'to' => $compareTo->toDateString()],
            'mode'       => $entrances ? 'entrances' : 'viewed',
            'sort'       => ['column' => $sort, 'dir' => $direction],
            'kpis'       => $kpis,
            'totals'     => $totals,
            'pages'      => $rows,
            'pagination' => ['page' => $page, 'per_page' => $perPage, 'total' => $total, 'last_page' => max(1, (int) ceil($total / $perPage))],
        ] + $this->series($from, $to, $plotPaths, $entrances));
    }

    /** Evoluția zilnică (Total + căile bifate) fără a reîncărca tabelul: `paths[]=/a&paths[]=/b`. */
    public function plot(Request $request): JsonResponse
    {
        ['from' => $from, 'to' => $to] = DateRangeRequest::parse($request);

        $paths = collect((array) $request->input('paths', []))->map(fn ($p): string => (string) $p)->filter()->unique()->take(self::MAX_PLOT)->values()->all();

        return response()->json($this->series($from, $to, $paths, $request->input('mode') === 'entrances'));
    }

    public function detail(Request $request): JsonResponse
    {
        ['from' => $from, 'to' => $to] = DateRangeRequest::parse($request);

        $path  = PageTitles::normalizePath((string) $request->input('path', '/'));
        $range = [$from->format('Y-m-d H:i:s'), $to->format('Y-m-d H:i:s.v')];

        $row = $this->rollup($from, $to)->where('page_url', $path)
            ->selectRaw('page_url, '.self::TITLE.' AS page_title, '.collect(self::COLUMNS)->map(fn (string $sql, string $key): string => "{$sql} AS m_{$key}")->implode(', '))
            ->groupBy('page_url')->first();

        $page  = $this->withDistinctUsers([$row ? $this->row($row) : $this->emptyRow($path)], $from, $to, true)[0];
        $page  = Segment::current()->active() ? $this->segmentedPage($page, $path, $range) : $page;
        $views = (int) $page['views'];

        $events = fn () => KpiQuery::events(segment: true)->where('page_url', $path)->whereBetween('created_at', $range);

        return response()->json([
            'period'     => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'page'       => $page,
            'series'     => $this->daily($events(), $from, $to),
            'scroll'     => $this->scroll($events(), $views),
            'clicks'     => $this->clicks($events()),
            'bands'      => $this->bands($events()),
            'products'   => $this->products($events()),
            'conversion' => $this->conversion($path, $range, $events()),
        ]);
    }

    private function rollup(Carbon $from, Carbon $to)
    {
        return DB::table('kpi_daily_pages')->whereBetween('date', [$from->toDateString(), $to->toDateString()]);
    }

    /**
     * Un rând al tabelului din agregatele SQL.
     *
     * @return array<string, mixed>
     */
    private function row(object $row): array
    {
        $round = fn ($value, int $digits = 1): ?float => $value === null ? null : round((float) $value, $digits);

        return [
            'page_url'           => $row->page_url,
            'title'              => $row->page_title ?: null,
            'views'              => (int) $row->m_views,
            'users'              => (int) $row->m_users,
            'engagement_seconds' => (int) $row->m_engagement_seconds,
            'new_users'          => (int) $row->m_new_users,
            'views_per_user'     => $round($row->m_views_per_user, 2),
            'avg_engagement'     => $round($row->m_avg_engagement, 0),
            'scroll_75'          => $round($row->m_scroll_75),
            'clicks'             => (int) $row->m_clicks,
            'key_events'         => (int) $row->m_key_events,
            'sessions'           => (int) $row->m_sessions,
            'entrances'          => (int) $row->m_entrances,
            'bounce_rate'        => $round($row->m_bounce_rate),
            'key_event_rate'     => $round($row->m_key_event_rate),
            'purchases'          => (int) $row->m_purchases,
            'revenue'            => round((float) $row->m_revenue, 2),
        ];
    }

    /**
     * Utilizatorii DISTINCȚI (cookie-uri cu `page_view`) pe perioadă, pentru căile date, din `kpi_events`
     * (indexul `(page_url, created_at)`); din ei se refac vizualizările per utilizator și timpul mediu de implicare.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function withDistinctUsers(array $rows, Carbon $from, Carbon $to, bool $segment = false): array
    {
        if ($rows === []) {
            return $rows;
        }

        $users = PageTitles::pageViews($from->format('Y-m-d H:i:s'), $to->format('Y-m-d H:i:s.v'), $segment)
            ->whereIn('page_url', array_column($rows, 'page_url'))->whereNotNull('cookie_id')
            ->selectRaw('page_url, COUNT(DISTINCT cookie_id) AS n')->groupBy('page_url')->pluck('n', 'page_url');

        return array_map(function (array $row) use ($users): array {
            $distinct = (int) ($users[$row['page_url']] ?? 0);

            return [
                'users'          => $distinct,
                'views_per_user' => $distinct > 0 ? round($row['views'] / $distinct, 2) : null,
                'avg_engagement' => $distinct > 0 ? round($row['engagement_seconds'] / $distinct, 0) : null,
            ] + $row;
        }, $rows);
    }

    /**
     * Cu un segment activ, cifrele de bază ale paginii se refac din evenimentele / sesiunile brute (rollup-ul nu are segmente).
     *
     * @param  array<string, mixed>  $page
     * @param  array{0: string, 1: string}  $range
     * @return array<string, mixed>
     */
    private function segmentedPage(array $page, string $path, array $range): array
    {
        $views = KpiQuery::events(segment: true)->where('event_name', 'page_view')->where('page_url', $path)->whereBetween('created_at', $range)
            ->selectRaw('COUNT(*) AS views, COUNT(DISTINCT session_id) AS sessions, COUNT(DISTINCT cookie_id) AS users')->first();
        $landing = KpiQuery::sessions(segment: true)->where('landing_page', $path)->whereBetween('started_at', $range)
            ->selectRaw('COUNT(*) AS entrances, COALESCE(SUM(page_views <= 1), 0) AS bounces')->first();

        $entrances = (int) $landing->entrances;
        $users     = (int) $views->users;

        return [
            'views'          => (int) $views->views,
            'sessions'       => (int) $views->sessions,
            'users'          => $users,
            'views_per_user' => $users > 0 ? round($views->views / $users, 2) : null,
            'entrances'      => $entrances,
            'bounce_rate'    => $entrances > 0 ? round($landing->bounces / $entrances * 100, 1) : null,
        ] + $page;
    }

    /** @return array<string, mixed> */
    private function emptyRow(string $path): array
    {
        return $this->row((object) (['page_url' => $path, 'page_title' => null] + array_combine(array_map(fn (string $k): string => 'm_'.$k, array_keys(self::COLUMNS)), array_fill(0, count(self::COLUMNS), 0))));
    }

    /**
     * Totaluri pe perioadă (cardurile KPI și procentul din total de sub cifrele tabelului).
     *
     * @return array<string, int|float>
     */
    private function totals(Carbon $from, Carbon $to): array
    {
        $range = [$from->format('Y-m-d H:i:s'), $to->format('Y-m-d H:i:s.v')];
        $key   = 'nar:pages-totals:'.md5(implode('|', [...$range, (int) config('kpi.exclude_internal', true)]));

        return Cache::remember($key, (int) config('nova-ai-report.cache_ttl', 300), fn (): array => $this->computeTotals($from, $to, $range));
    }

    /**
     * Metricile per sesiune / per utilizator (sesiuni, utilizatori, utilizatori noi, evenimente-cheie) se numără direct
     * din `kpi_sessions` / `kpi_events` pe interval — suma pe pagini ar număra aceeași sesiune la fiecare pagină văzută.
     * Vizualizările, intrările, respingerile, clickurile, implicarea și derularea sunt per pagină și se adună din rollup.
     *
     * @param  array{0: string, 1: string}  $range
     * @return array<string, int|float>
     */
    private function computeTotals(Carbon $from, Carbon $to, array $range): array
    {
        $sum = $this->rollup($from, $to)->selectRaw(collect(self::COLUMNS)->only(['views', 'clicks', 'entrances', 'purchases', 'revenue', 'users', 'new_users', 'key_events', 'sessions'])
            ->map(fn (string $sql, string $key): string => "COALESCE({$sql}, 0) AS m_{$key}")->implode(', ').', COALESCE(SUM(engagement_seconds), 0) AS engagement, COALESCE(SUM(bounces), 0) AS bounces, COALESCE(SUM(scroll_75), 0) AS scroll')->first();

        $hasCookies = Schema::hasColumn('kpi_sessions', 'cookie_id') && Schema::hasColumn('kpi_sessions', 'is_new_visitor');
        $users      = $hasCookies ? (int) KpiQuery::sessions()->whereBetween('started_at', $range)->whereNotNull('cookie_id')->distinct()->count('cookie_id') : 0;
        $newUsers   = $hasCookies ? (int) KpiQuery::sessions()->whereBetween('started_at', $range)->whereNotNull('cookie_id')->where('is_new_visitor', 1)->distinct()->count('cookie_id') : 0;
        $sessions   = (int) PageTitles::pageViews($range[0], $range[1])->whereNotNull('session_id')->distinct()->count('session_id');
        $keyEvents  = (int) KpiQuery::events()->whereBetween('created_at', $range)->whereNotNull('session_id')
            ->where(fn ($q) => $q->whereIn('event_name', ['add_to_cart', 'begin_checkout'])->orWhere(fn ($q) => $q->whereIn('event_name', ['purchase', 'newsletter_signup'])->where('source', 'backend')))
            ->distinct()->count('session_id');

        $users = $users > 0 ? $users : (int) $sum->m_users;

        return [
            'views'          => (int) $sum->m_views,
            'users'          => $users,
            'new_users'      => $newUsers,
            'clicks'         => (int) $sum->m_clicks,
            'key_events'     => $keyEvents,
            'sessions'       => $sessions,
            'entrances'      => (int) $sum->m_entrances,
            'purchases'      => (int) $sum->m_purchases,
            'revenue'        => round((float) $sum->m_revenue, 2),
            'avg_engagement' => $users            > 0 ? round($sum->engagement / $users, 0) : 0,
            'bounce_rate'    => $sum->m_entrances > 0 ? round($sum->bounces / $sum->m_entrances * 100, 1) : 0,
            'scroll_75'      => $sum->m_views     > 0 ? round($sum->scroll / $sum->m_views * 100, 1) : 0,
            'views_per_user' => $users            > 0 ? round($sum->m_views / $users, 2) : 0,
            'key_event_rate' => $sessions         > 0 ? round($keyEvents / $sessions * 100, 1) : 0,
        ];
    }

    /**
     * Căile din grafic: cele cerute explicit (`plot[]`), altfel primele 5 ale ordinii curente.
     *
     * @return list<string>
     */
    private function plotPaths(Request $request, \Closure $query, string $metrics, string $sort, string $direction, ?array $firstPage = null): array
    {
        $requested = collect((array) $request->input('plot', []))->map(fn ($p): string => (string) $p)->filter()->unique()->take(self::MAX_PLOT)->values()->all();

        if ($requested !== []) {
            return $requested;
        }

        if ($firstPage !== null) {
            return array_slice($firstPage, 0, self::DEFAULT_PLOT);
        }

        return $query()->addSelect(DB::raw($metrics))->orderByRaw('m_'.$sort.' '.$direction.', page_url ASC')->limit(self::DEFAULT_PLOT)->pluck('page_url')->all();
    }

    /**
     * Seria zilnică: linia Total + câte o linie pe cale (vizualizări sau intrări, după mod), zilele fără date cu 0.
     *
     * @param  list<string>  $paths
     * @return array{series: list<array<string, mixed>>, plot: list<array{key: string, page_url: string, title: ?string}>, plot_metric: string}
     */
    private function series(Carbon $from, Carbon $to, array $paths, bool $entrances): array
    {
        if (Segment::current()->active()) {
            return $this->rawSeries($from, $to, $paths, $entrances);
        }

        $metric = $entrances ? 'entrances' : 'views';

        $totals = $this->rollup($from, $to)->selectRaw("date, SUM({$metric}) AS value")->groupBy('date')->pluck('value', 'date');
        $byPath = $paths === [] ? collect() : $this->rollup($from, $to)->whereIn('page_url', $paths)
            ->selectRaw("date, page_url, SUM({$metric}) AS value")->groupBy('date', 'page_url')->get()->groupBy('page_url');
        $titles = $paths === [] ? collect() : $this->rollup($from, $to)->whereIn('page_url', $paths)
            ->selectRaw('page_url, '.self::TITLE.' AS page_title')->groupBy('page_url')->pluck('page_title', 'page_url');

        $plot = [];
        foreach ($paths as $i => $path) {
            $plot[] = ['key' => 'p'.$i, 'page_url' => $path, 'title' => ($titles[$path] ?? null) ?: null];
        }

        $series = [];
        for ($day = $from->copy()->startOfDay(); $day->lte($to); $day->addDay()) {
            $date = $day->toDateString();
            $row  = ['date' => $date, 'total' => (int) ($totals[$date] ?? 0)];

            foreach ($plot as $line) {
                $match             = collect($byPath[$line['page_url']] ?? [])->first(fn ($r): bool => substr((string) $r->date, 0, 10) === $date);
                $row[$line['key']] = (int) ($match->value ?? 0);
            }

            $series[] = $row;
        }

        return ['series' => $series, 'plot' => $plot, 'plot_metric' => $metric];
    }

    /* ─────────── cu un segment activ: totul din date brute (rollup-ul nu are dimensiunile segmentului) ─────────── */

    /**
     * Rândurile pe pagină ale intervalului, calculate din `kpi_events` / `kpi_sessions` cu segmentul curent (aceleași
     * definiții ca rollup-ul zilnic, prin `PageAggregator::compute`); în cache pe cheia perioadă + segment.
     *
     * @return list<array<string, mixed>>
     */
    private function segmentedRows(Carbon $from, Carbon $to): array
    {
        $segment = Segment::current();
        $key     = 'nar:pages-rows:'.md5(implode('|', [$from->toDateString(), $to->toDateString(), $segment->device, $segment->visitors, $segment->source, $segment->medium, (int) config('kpi.exclude_internal', true)]));

        return Cache::remember($key, (int) config('nova-ai-report.cache_ttl', 300), fn (): array => app(PageAggregator::class)->compute(
            [$from->format('Y-m-d H:i:s'), $to->format('Y-m-d H:i:s.v')],
            fn (?string $alias = null) => KpiQuery::events($alias, segment: true),
            fn (?string $alias = null) => KpiQuery::sessions($alias, segment: true),
        ));
    }

    /**
     * Un rând al tabelului din valorile brute ale unei pagini (aceleași câmpuri ca la `row()`).
     *
     * @param  array<string, mixed>  $r
     * @return array<string, mixed>
     */
    private function segmentedRow(array $r): array
    {
        $users = (int) $r['users'];

        return [
            'page_url'           => $r['page_url'],
            'title'              => $r['title'],
            'views'              => $r['views'],
            'users'              => $users,
            'new_users'          => $r['new_users'],
            'engagement_seconds' => $r['engagement_seconds'],
            'views_per_user'     => $users      > 0 ? round($r['views'] / $users, 2) : null,
            'avg_engagement'     => $users      > 0 ? round($r['engagement_seconds'] / $users, 0) : null,
            'scroll_75'          => $r['views'] > 0 ? round(min($r['scroll_75'], $r['views']) / $r['views'] * 100, 1) : null,
            'clicks'             => $r['clicks'],
            'key_events'         => $r['key_events'],
            'sessions'           => $r['sessions'],
            'entrances'          => $r['entrances'],
            'bounce_rate'        => $r['entrances'] > 0 ? round($r['bounces'] / $r['entrances'] * 100, 1) : null,
            'key_event_rate'     => $r['sessions']  > 0 ? round($r['key_events'] / $r['sessions'] * 100, 1) : null,
            'purchases'          => $r['purchases'],
            'revenue'            => $r['revenue'],
        ];
    }

    /**
     * Totalurile perioadei cu segmentul: sumele per pagină din rânduri; sesiunile / utilizatorii / utilizatorii noi /
     * evenimentele-cheie, distincte, direct din date brute (altfel o sesiune s-ar număra la fiecare pagină văzută).
     *
     * @return array<string, int|float>
     */
    private function segmentedTotals(Carbon $from, Carbon $to): array
    {
        $rows  = $this->segmentedRows($from, $to);
        $sum   = fn (string $key): int => (int) array_sum(array_column($rows, $key));
        $range = [$from->format('Y-m-d H:i:s'), $to->format('Y-m-d H:i:s.v')];

        $sessions  = (int) PageTitles::pageViews($range[0], $range[1], true)->whereNotNull('session_id')->distinct()->count('session_id');
        $users     = (int) KpiQuery::sessions(segment: true)->whereBetween('started_at', $range)->whereNotNull('cookie_id')->distinct()->count('cookie_id');
        $newUsers  = (int) KpiQuery::sessions(segment: true)->whereBetween('started_at', $range)->whereNotNull('cookie_id')->where('is_new_visitor', 1)->distinct()->count('cookie_id');
        $keyEvents = (int) KpiQuery::events(segment: true)->whereBetween('created_at', $range)->whereNotNull('session_id')
            ->where(fn ($q) => $q->whereIn('event_name', ['add_to_cart', 'begin_checkout'])->orWhere(fn ($q) => $q->whereIn('event_name', ['purchase', 'newsletter_signup'])->where('source', 'backend')))
            ->distinct()->count('session_id');

        $views     = $sum('views');
        $entrances = $sum('entrances');

        return [
            'views'          => $views,
            'users'          => $users,
            'new_users'      => $newUsers,
            'clicks'         => $sum('clicks'),
            'key_events'     => $keyEvents,
            'sessions'       => $sessions,
            'entrances'      => $entrances,
            'purchases'      => $sum('purchases'),
            'revenue'        => round((float) array_sum(array_column($rows, 'revenue')), 2),
            'avg_engagement' => $users     > 0 ? round($sum('engagement_seconds') / $users, 0) : 0,
            'bounce_rate'    => $entrances > 0 ? round($sum('bounces') / $entrances * 100, 1) : 0,
            'scroll_75'      => $views     > 0 ? round(min($sum('scroll_75'), $views) / $views * 100, 1) : 0,
            'views_per_user' => $users     > 0 ? round($views / $users, 2) : 0,
            'key_event_rate' => $sessions  > 0 ? round($keyEvents / $sessions * 100, 1) : 0,
        ];
    }

    /**
     * Lista paginilor cu segment activ: filtrare, sortare și paginare pe rândurile brute.
     *
     * @param  array{0: Carbon, 1: Carbon, 2: Carbon, 3: Carbon}  $dates
     */
    private function segmentedIndex(Request $request, array $dates, bool $entrances, string $sort, string $direction, int $page, int $perPage, string $search): JsonResponse
    {
        [$from, $to, $compareFrom, $compareTo] = $dates;

        $rows = collect($this->segmentedRows($from, $to))
            ->when($entrances, fn ($c) => $c->filter(fn (array $r): bool => $r['entrances'] > 0))
            ->when($search !== '', fn ($c) => $c->filter(fn (array $r): bool => mb_stripos($r['page_url'], $search) !== false || mb_stripos((string) $r['title'], $search) !== false))
            ->map(fn (array $r): array => $this->segmentedRow($r));

        $sorted = $rows->sort(function (array $a, array $b) use ($sort, $direction): int {
            $cmp = ($a[$sort] ?? 0) <=> ($b[$sort] ?? 0);

            return ($direction === 'asc' ? $cmp : -$cmp) ?: strcmp($a['page_url'], $b['page_url']);
        })->values();

        $total     = $sorted->count();
        $pageRows  = $sorted->forPage($page, $perPage)->values()->all();
        $totals    = $this->segmentedTotals($from, $to);
        $previous  = $this->segmentedTotals($compareFrom, $compareTo);
        $kpis      = [];
        foreach ($totals as $key => $value) {
            $kpis[$key] = ['current' => $value, 'previous' => $previous[$key], 'delta_pct' => DateRangeRequest::delta($value, $previous[$key])];
        }

        $requested = collect((array) $request->input('plot', []))->map(fn ($p): string => (string) $p)->filter()->unique()->take(self::MAX_PLOT)->values()->all();
        $plotPaths = $requested !== [] ? $requested : $sorted->take(self::DEFAULT_PLOT)->pluck('page_url')->all();

        return response()->json([
            'period'     => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'compare'    => ['from' => $compareFrom->toDateString(), 'to' => $compareTo->toDateString()],
            'mode'       => $entrances ? 'entrances' : 'viewed',
            'segmented'  => true,
            'sort'       => ['column' => $sort, 'dir' => $direction],
            'kpis'       => $kpis,
            'totals'     => $totals,
            'pages'      => $pageRows,
            'pagination' => ['page' => $page, 'per_page' => $perPage, 'total' => $total, 'last_page' => max(1, (int) ceil($total / $perPage))],
        ] + $this->rawSeries($from, $to, $plotPaths, $entrances));
    }

    /**
     * Seria zilnică cu segment: vizualizările (sau intrările) pe zi din date brute, linia Total + căile cerute.
     *
     * @param  list<string>  $paths
     * @return array{series: list<array<string, mixed>>, plot: list<array{key: string, page_url: string, title: ?string}>, plot_metric: string}
     */
    private function rawSeries(Carbon $from, Carbon $to, array $paths, bool $entrances): array
    {
        $range = [$from->format('Y-m-d H:i:s'), $to->format('Y-m-d H:i:s.v')];
        $base  = $entrances
            ? KpiQuery::sessions(segment: true)->whereNotNull('landing_page')->whereBetween('started_at', $range)->selectRaw('DATE(started_at) AS day, landing_page AS path, COUNT(*) AS n')
            : PageTitles::pageViews($range[0], $range[1], true)->whereNotNull('page_url')->selectRaw('DATE(created_at) AS day, page_url AS path, COUNT(*) AS n');

        $by = [];
        foreach ($base->groupBy('day', 'path')->get() as $row) {
            $by[$row->day][$row->path] = (int) $row->n;
        }

        $titles = collect($this->segmentedRows($from, $to))->pluck('title', 'page_url');
        $plot   = [];
        foreach ($paths as $i => $path) {
            $plot[] = ['key' => 'p'.$i, 'page_url' => $path, 'title' => $titles[$path] ?? null];
        }

        $series = [];
        for ($day = $from->copy()->startOfDay(); $day->lte($to); $day->addDay()) {
            $date = $day->toDateString();
            $row  = ['date' => $date, 'total' => array_sum($by[$date] ?? [])];
            foreach ($plot as $line) {
                $row[$line['key']] = $by[$date][$line['page_url']] ?? 0;
            }
            $series[] = $row;
        }

        return ['series' => $series, 'plot' => $plot, 'plot_metric' => $entrances ? 'entrances' : 'views'];
    }

    /**
     * Vizualizări și sesiuni pe zi, cu zilele fără trafic completate cu 0.
     *
     * @return list<array{date: string, page_views: int, sessions: int}>
     */
    private function daily($events, Carbon $from, Carbon $to): array
    {
        $byDay = $events->where('event_name', 'page_view')
            ->selectRaw('DATE(created_at) AS day, COUNT(*) AS views, COUNT(DISTINCT session_id) AS sessions')
            ->groupBy('day')->get()->keyBy('day');

        $series = [];
        for ($day = $from->copy()->startOfDay(); $day->lte($to); $day->addDay()) {
            $key      = $day->toDateString();
            $series[] = ['date' => $key, 'page_views' => (int) ($byDay[$key]->views ?? 0), 'sessions' => (int) ($byDay[$key]->sessions ?? 0)];
        }

        return $series;
    }

    /**
     * Derularea: vizualizările care au atins fiecare prag 25/50/75/100 (tracker-ul emite câte un `scroll_depth` per prag și
     * per încărcare de pagină), ca procent din vizualizările paginii.
     *
     * @return list<array{depth: int, views: int, pct: ?float}>
     */
    private function scroll($events, int $views): array
    {
        $marks = $events->where('event_name', 'scroll_depth')->whereIn('numeric_value', [25, 50, 75, 100])
            ->selectRaw('CAST(numeric_value AS UNSIGNED) AS mark, COUNT(*) AS n')->groupBy('mark')->pluck('n', 'mark');

        return collect([25, 50, 75, 100])->map(fn (int $depth): array => [
            'depth' => $depth,
            'views' => (int) ($marks[$depth] ?? 0),
            'pct'   => $views > 0 ? round(min((int) ($marks[$depth] ?? 0), $views) / $views * 100, 1) : null,
        ])->all();
    }

    /** @return list<array{event_name: string, clicks: int}> */
    private function clicks($events): array
    {
        $counts = $events->whereIn('event_name', ['band_click', 'select_item', 'search_result_click', 'rage_click'])
            ->selectRaw('event_name, COUNT(*) AS clicks')->groupBy('event_name')->pluck('clicks', 'event_name');

        return collect(['band_click', 'select_item', 'search_result_click', 'rage_click'])
            ->map(fn (string $name): array => ['event_name' => $name, 'clicks' => (int) ($counts[$name] ?? 0)])->all();
    }

    /**
     * Benzile de conținut ale paginii: vizualizări, clickuri, rata de click și poziția (în ordinea paginii).
     *
     * @return list<array<string, mixed>>
     */
    private function bands($events): array
    {
        return $events->whereIn('event_name', ['band_view', 'band_click'])
            ->selectRaw("params->>'$.block_id' AS block_id, MAX(params->>'$.layout') AS layout, MIN(CAST(params->>'$.position' AS UNSIGNED)) AS position, SUM(event_name = 'band_view') AS views, SUM(event_name = 'band_click') AS clicks")
            ->groupByRaw("params->>'$.block_id'")
            ->havingRaw('block_id IS NOT NULL')
            ->orderByRaw('position IS NULL, position')->get()
            ->map(fn ($r): array => [
                'block_id'   => (int) $r->block_id,
                'layout'     => $r->layout,
                'position'   => $r->position !== null ? (int) $r->position : null,
                'views'      => (int) $r->views,
                'clicks'     => (int) $r->clicks,
                'click_rate' => $r->views > 0 ? round($r->clicks / $r->views * 100, 2) : null,
            ])->pipe(fn ($rows): array => BandDetails::describe($rows->all()));
    }

    /**
     * Produsele cele mai apăsate pe pagină (`select_item` și `band_click` cu `product_id`).
     *
     * @return list<array{product_id: int, product_name: ?string, clicks: int}>
     */
    private function products($events): array
    {
        $rows = $events->whereIn('event_name', ['select_item', 'band_click'])->whereNotNull('product_id')
            ->selectRaw('product_id, COUNT(*) AS clicks')->groupBy('product_id')->orderByRaw('COUNT(*) DESC')->limit(10)->get();

        $names = ProductNames::for($rows->pluck('product_id')->all());

        return $rows->map(fn ($r): array => ['product_id' => (int) $r->product_id, 'product_name' => $names[$r->product_id] ?? null, 'clicks' => (int) $r->clicks])->all();
    }

    /**
     * Conversia din pagină: sesiunile care au văzut pagina în interval și ce au făcut în coș / comandă (oriunde pe site).
     *
     * @param  array{0: string, 1: string}  $range
     * @return array<string, int|float|null>
     */
    private function conversion(string $path, array $range, $pageEvents): array
    {
        $sessionIds = KpiQuery::events(segment: true)->where('event_name', 'page_view')->where('page_url', $path)
            ->whereBetween('created_at', $range)->whereNotNull('session_id')->select('session_id')->distinct();

        $viewed = (int) DB::query()->fromSub($sessionIds, 's')->count();

        $after = KpiQuery::events()->whereIn('session_id', $sessionIds)->whereBetween('created_at', $range)
            ->selectRaw("
                COUNT(DISTINCT CASE WHEN event_name = 'add_to_cart' THEN session_id END) AS cart_sessions,
                SUM(event_name = 'add_to_cart') AS add_to_cart,
                COUNT(DISTINCT CASE WHEN event_name = 'purchase' AND source = 'backend' THEN session_id END) AS purchase_sessions,
                COUNT(DISTINCT CASE WHEN event_name = 'purchase' AND source = 'backend' THEN order_id END) AS orders,
                COALESCE(SUM(CASE WHEN event_name = 'purchase' AND source = 'backend' THEN numeric_value END), 0) AS revenue
            ")->first();

        $cartOnPage = (int) $pageEvents->where('event_name', 'add_to_cart')->count();

        return [
            'sessions'                => $viewed,
            'cart_sessions'           => (int) ($after->cart_sessions ?? 0),
            'add_to_cart'             => (int) ($after->add_to_cart ?? 0),
            'add_to_cart_on_page'     => $cartOnPage,
            'purchase_sessions'       => (int) ($after->purchase_sessions ?? 0),
            'orders'                  => (int) ($after->orders ?? 0),
            'revenue'                 => round((float) ($after->revenue ?? 0), 2),
            'cart_rate'               => $viewed > 0 ? round((int) $after->cart_sessions / $viewed * 100, 2) : null,
            'conversion_rate'         => $viewed > 0 ? round((int) $after->purchase_sessions / $viewed * 100, 2) : null,
        ];
    }
}
