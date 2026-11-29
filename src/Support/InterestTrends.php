<?php

namespace Concept24\NovaAiReport\Support;

use App\Modules\Kpi\Aggregators\InterestAggregator;
use App\Modules\Kpi\Support\InternalTraffic;
use Carbon\CarbonImmutable;
use Concept24\NovaAiReport\Contracts\InterestInsightsProvider;
use Concept24\NovaAiReport\Http\Support\KpiTables;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Interesele vizitatorilor, din rollup-ul `kpi_daily_interests` (aplicația îl scrie): nodurile sferei, trendul, arcele,
 * ce urcă / ce coboară, termenii fără rezultat, matricea interes–conversie. Folosit de fila „Interese”, de cardul de pe
 * tabloul principal, de unealta MCP și de regulile de alertă.
 *
 * - perioada = ultimele N zile ÎNCHEIATE (fără ziua de azi), comparate cu cele N dinainte; rezultatul se ține în cache;
 * - interesul = cota din scorul dimensiunii, normalizată la cel mai mare nod (0–100); trendul = schimbarea cotei față de
 *   perioada anterioară, doar când ambele perioade au cel puțin `interests.min_sessions` sesiuni;
 * - vizitatorii distincți NU se adună din zile: se numără direct din `kpi_events`, doar pentru nodurile afișate;
 * - arcele (sesiuni în care apar două noduri) se calculează la citire, din ultimele 30 de zile încheiate.
 *
 * Contractul JSON e în docblock-ul lui `overview()`.
 */
final class InterestTrends
{
    public const DAYS = [7, 30, 90];

    public const DEVICES = ['all', 'desktop', 'mobile', 'tablet', 'unknown'];

    public const VISITORS = ['all', 'new', 'returning', 'unknown'];

    /** @var array<string, int> Câte noduri se arată pe dimensiune. */
    public const LIMITS = ['category' => 10, 'attribute_value' => 10, 'brand' => 6];

    private const LINK_DAYS = 30;

    private const LINKS_PER_SESSION = 5;

    private const LINK_MIN_SESSIONS = 2;

    private const TREND_THRESHOLD = 10.0;

    private const WEEKS = 12;

    /**
     * @return array{
     *     available: bool, enough_data: bool, days: int, device: string, visitor: string,
     *     period: array<string, string>, totals: array<string, int|float>,
     *     nodes: list<array<string, mixed>>, links: list<array<string, mixed>>, rising: list<array<string, mixed>>,
     *     falling: list<array<string, mixed>>, no_results: list<array<string, mixed>>, matrix: list<array<string, mixed>>,
     *     insights: list<array<string, mixed>>
     * }
     */
    public static function overview(int $days = 30, string $device = 'all', string $visitor = 'all'): array
    {
        $days    = in_array($days, self::DAYS, true) ? $days : 30;
        $device  = in_array($device, self::DEVICES, true) ? $device : 'all';
        $visitor = in_array($visitor, self::VISITORS, true) ? $visitor : 'all';

        $to  = CarbonImmutable::today()->subDay();
        $key = 'nova-ai-report:interests:'.md5(implode('|', [$days, $device, $visitor, $to->toDateString(), app()->getLocale()]));

        $core = KpiTables::interestsAvailable()
            ? Cache::remember($key, now()->addMinutes((int) config('nova-ai-report.interests.cache_minutes', 15)), fn (): array => self::compute($days, $device, $visitor, $to))
            : self::blank($days, $device, $visitor, $to, false);

        return $core + ['insights' => self::insights()];
    }

    /**
     * @return array<string, mixed>
     */
    private static function compute(int $days, string $device, string $visitor, CarbonImmutable $to): array
    {
        $from     = $to->subDays($days - 1);
        $prevTo   = $from->subDay();
        $prevFrom = $prevTo->subDays($days - 1);
        $min      = self::minSessions();

        $current  = self::periodTotals($from, $to, $device, $visitor);
        $previous = self::periodTotals($prevFrom, $prevTo, $device, $visitor);
        $enough   = $current['sessions']             >= $min;
        $trendOk  = $enough && $previous['sessions'] >= $min;

        $payload = self::blank($days, $device, $visitor, $to, true);

        $rows     = self::rows($from, $to, $device, $visitor);
        $prevRows = self::rows($prevFrom, $prevTo, $device, $visitor);

        $nodes = [];

        foreach (self::LIMITS as $dimension => $limit) {
            $nodes = array_merge($nodes, self::dimensionNodes($dimension, $limit, $rows[$dimension] ?? [], $prevRows[$dimension] ?? [], $trendOk));
        }

        self::addVisitors($nodes, $from, $to, $device, $visitor);
        self::addWeekly($nodes, $to, $device, $visitor);

        $search     = self::searchTerms($from, $to, $prevFrom, $prevTo, $device, $visitor);
        $searchRows = $rows['search'] ?? [];

        $payload['enough_data'] = $enough;
        $payload['totals']      = [
            'sessions'   => $current['sessions'],
            'visitors'   => $current['visitors'],
            'score'      => round(array_sum(array_column($rows['category'] ?? [], 'score')), 1),
            'purchases'  => $current['purchases'],
            'searches'   => (int) array_sum(array_column($searchRows, 'searches')),
            'no_results' => (int) array_sum(array_column($searchRows, 'no_results')),
            'conversion' => $current['sessions'] > 0 ? round($current['purchases'] / $current['sessions'], 4) : 0.0,
        ];
        $payload['period'] = [
            'from'          => $from->toDateString(), 'to' => $to->toDateString(),
            'previous_from' => $prevFrom->toDateString(), 'previous_to' => $prevTo->toDateString(),
        ];
        $payload['nodes']      = $nodes;
        $payload['links']      = $nodes === [] ? [] : self::links($nodes, $to, $device, $visitor);
        $payload['rising']     = self::movers($nodes, 'up');
        $payload['falling']    = self::movers($nodes, 'down');
        $payload['no_results'] = $search;
        $payload['matrix']     = array_values(array_map(
            fn (array $node): array => ['id' => $node['id'], 'label' => $node['label'], 'interest' => $node['interest'], 'conversion' => $node['conversion']],
            array_filter($nodes, fn (array $node): bool => $node['dimension'] === 'category'),
        ));

        return $payload;
    }

    /**
     * @return array<string, mixed>
     */
    private static function blank(int $days, string $device, string $visitor, CarbonImmutable $to, bool $available): array
    {
        $from = $to->subDays($days - 1);

        return [
            'available'   => $available,
            'enough_data' => false,
            'days'        => $days,
            'device'      => $device,
            'visitor'     => $visitor,
            'period'      => [
                'from'          => $from->toDateString(), 'to' => $to->toDateString(),
                'previous_from' => $from->subDays($days)->toDateString(), 'previous_to' => $from->subDay()->toDateString(),
            ],
            'totals'     => ['sessions' => 0, 'visitors' => 0, 'score' => 0.0, 'purchases' => 0, 'searches' => 0, 'no_results' => 0, 'conversion' => 0.0],
            'nodes'      => [], 'links' => [], 'rising' => [], 'falling' => [], 'no_results' => [], 'matrix' => [],
        ];
    }

    private static function minSessions(): int
    {
        return max(1, (int) (config('nova-ai-report.interests.min_sessions') ?? config('kpi.interest.min_sessions', 20)));
    }

    /**
     * Sesiunile, vizitatorii și comenzile perioadei, numărate direct din evenimente (sesiunile distincte nu se adună din zile).
     *
     * @return array{sessions: int, visitors: int, purchases: int}
     */
    private static function periodTotals(CarbonImmutable $from, CarbonImmutable $to, string $device, string $visitor): array
    {
        $query = self::segment(
            InternalTraffic::events('e')->leftJoin('kpi_sessions as s', 's.session_id', '=', 'e.session_id'),
            $device,
            $visitor,
        )->whereBetween('e.created_at', self::range($from, $to));

        $row = $query->whereIn('e.event_name', ['page_view', 'purchase'])
            ->selectRaw("COUNT(DISTINCT CASE WHEN e.event_name = 'page_view' THEN e.session_id END) AS sessions,
                COUNT(DISTINCT CASE WHEN e.event_name = 'page_view' THEN COALESCE(NULLIF(e.cookie_id, ''), e.session_id) END) AS visitors,
                COUNT(DISTINCT CASE WHEN e.event_name = 'purchase' AND e.source = 'backend' THEN e.order_id END) AS purchases")
            ->first();

        return ['sessions' => (int) ($row->sessions ?? 0), 'visitors' => (int) ($row->visitors ?? 0), 'purchases' => (int) ($row->purchases ?? 0)];
    }

    private static function segment(Builder $query, string $device, string $visitor): Builder
    {
        if ($device !== 'all') {
            $query->whereRaw(InterestAggregator::DEVICE_SQL.' = ?', [$device]);
        }

        if ($visitor !== 'all') {
            $query->whereRaw(InterestAggregator::VISITOR_SQL.' = ?', [$visitor]);
        }

        return $query;
    }

    /**
     * @return array{0: string, 1: string}
     */
    private static function range(CarbonImmutable $from, CarbonImmutable $to): array
    {
        return [$from->format('Y-m-d').' 00:00:00', $to->format('Y-m-d').' 23:59:59.999'];
    }

    /**
     * Rândurile din rollup, însumate pe perioadă, pe dimensiune și cheie.
     *
     * @return array<string, array<string, array<string, mixed>>>
     */
    private static function rows(CarbonImmutable $from, CarbonImmutable $to, string $device, string $visitor): array
    {
        $out = [];

        $rows = DB::table('kpi_daily_interests')
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->where('device', $device)->where('visitor_type', $visitor)
            ->groupBy('dimension', 'dim_key')
            ->selectRaw('dimension, dim_key, MAX(label) AS label, SUM(score) AS score, SUM(sessions) AS sessions, SUM(purchases) AS purchases,
                SUM(searches) AS searches, SUM(no_results) AS no_results')
            ->get();

        foreach ($rows as $row) {
            $out[$row->dimension][(string) $row->dim_key] = [
                'key'        => (string) $row->dim_key,
                'label'      => $row->label,
                'score'      => (float) $row->score,
                'sessions'   => (int) $row->sessions,
                'purchases'  => (int) $row->purchases,
                'searches'   => (int) $row->searches,
                'no_results' => (int) $row->no_results,
            ];
        }

        return $out;
    }

    /**
     * Nodurile unei dimensiuni: primele după scor, cu eticheta curentă; categoriile / brandurile / valorile șterse sau inactive se ascund.
     *
     * @param  array<string, array<string, mixed>>  $rows
     * @param  array<string, array<string, mixed>>  $previous
     * @return list<array<string, mixed>>
     */
    private static function dimensionNodes(string $dimension, int $limit, array $rows, array $previous, bool $trendOk): array
    {
        if ($rows === []) {
            return [];
        }

        uasort($rows, fn (array $a, array $b): int => $b['score'] <=> $a['score']);

        $total     = array_sum(array_column($rows, 'score'));
        $prevTotal = array_sum(array_column($previous, 'score'));
        $labels    = self::labels($dimension, array_keys(array_slice($rows, 0, $limit * 3, true)));
        $nodes     = [];

        foreach ($rows as $key => $row) {
            if (count($nodes) >= $limit) {
                break;
            }

            if (! isset($labels[$key]) || $row['score'] <= 0) {
                continue;
            }

            $share     = $total     > 0 ? $row['score']                                      / $total : 0.0;
            $prevShare = $prevTotal > 0 && isset($previous[$key]) ? $previous[$key]['score'] / $prevTotal : 0.0;

            [$trend, $status] = self::trend($share, $prevShare, $trendOk, isset($previous[$key]));

            $nodes[] = [
                'id'           => $dimension.':'.$key,
                'dimension'    => $dimension,
                'key'          => (string) $key,
                'label'        => $labels[$key]['label'],
                'group'        => $labels[$key]['group'] ?? null,
                'interest'     => 0,
                'share'        => round($share, 4),
                'trend'        => $trend,
                'trend_status' => $status,
                'sessions'     => $row['sessions'],
                'visitors'     => null,
                'purchases'    => $row['purchases'],
                'conversion'   => $row['sessions'] > 0 ? round($row['purchases'] / $row['sessions'], 4) : 0.0,
                'weekly'       => array_fill(0, self::WEEKS, 0.0),
                'url'          => $labels[$key]['url'],
            ];
        }

        $max = $nodes === [] ? 0.0 : max(array_column($nodes, 'share'));

        foreach ($nodes as &$node) {
            $node['interest'] = $max > 0 ? (int) round($node['share'] / $max * 100) : 0;
        }

        return $nodes;
    }

    /**
     * @return array{0: float|null, 1: string}
     */
    private static function trend(float $share, float $prevShare, bool $trendOk, bool $hadPrevious): array
    {
        if (! $trendOk) {
            return [null, $hadPrevious ? 'flat' : 'new'];
        }

        if ($prevShare <= 0) {
            return [null, 'new'];
        }

        $trend = round(($share - $prevShare) / $prevShare * 100, 1);

        return [$trend, $trend >= self::TREND_THRESHOLD ? 'up' : ($trend <= -self::TREND_THRESHOLD ? 'down' : 'flat')];
    }

    /**
     * Etichetele curente (limba aplicației, apoi orice limbă), numai pentru intrările active; cheile absente sunt ascunse.
     *
     * @param  list<string|int>  $keys
     * @return array<string, array{label: string, group?: string|null, url: string|null}>
     */
    private static function labels(string $dimension, array $keys): array
    {
        $ids = array_values(array_filter(array_map('intval', $keys)));

        if ($ids === []) {
            return [];
        }

        $locale   = app()->getLocale();
        $fallback = (string) config('app.fallback_locale');
        $pick     = function ($rows, string $field) use ($locale, $fallback): ?string {
            $row = $rows->firstWhere('locale', $locale) ?? $rows->firstWhere('locale', $fallback) ?? $rows->first(fn ($r): bool => (string) $r->{$field} !== '');

            return $row !== null && (string) $row->{$field} !== '' ? (string) $row->{$field} : null;
        };

        $out = [];

        if ($dimension === 'category') {
            $active = DB::table('site_categories')->whereIn('id', $ids)->where('is_active', 1)->whereNull('deleted_at')->pluck('id');
            $trans  = DB::table('site_categories_trans')->whereIn('category_id', $active)->get(['category_id', 'locale', 'title'])->groupBy('category_id');

            foreach ($active as $id) {
                if ($title = $pick($trans->get($id, collect()), 'title')) {
                    $out[(string) $id] = ['label' => $title, 'url' => self::novaUrl('category', 'categories', (int) $id)];
                }
            }
        } elseif ($dimension === 'brand') {
            foreach (DB::table('site_brands')->whereIn('id', $ids)->where('is_active', 1)->whereNull('deleted_at')->get(['id', 'name']) as $brand) {
                if ((string) $brand->name !== '') {
                    $out[(string) $brand->id] = ['label' => (string) $brand->name, 'url' => self::novaUrl('brand', 'brands', (int) $brand->id)];
                }
            }
        } else {
            $values = DB::table('site_attributes_values as v')->join('site_attributes as a', 'a.id', '=', 'v.attribute_id')
                ->whereIn('v.id', $ids)->whereNull('v.deleted_at')->whereNull('a.deleted_at')
                ->get(['v.id', 'v.attribute_id', 'v.slug']);
            $valueNames = DB::table('site_attributes_values_trans')->whereIn('attribute_value_id', $values->pluck('id'))->get(['attribute_value_id', 'locale', 'name'])->groupBy('attribute_value_id');
            $attrNames  = DB::table('site_attributes_trans')->whereIn('attribute_id', $values->pluck('attribute_id')->unique())->get(['attribute_id', 'locale', 'name'])->groupBy('attribute_id');

            foreach ($values as $value) {
                $name = $pick($valueNames->get($value->id, collect()), 'name') ?? ((string) $value->slug !== '' ? (string) $value->slug : null);

                if ($name !== null) {
                    $out[(string) $value->id] = [
                        'label' => $name,
                        'group' => $pick($attrNames->get($value->attribute_id, collect()), 'name'),
                        'url'   => self::novaUrl('attribute', 'attributes', (int) $value->attribute_id),
                    ];
                }
            }
        }

        return $out;
    }

    private static function novaUrl(string $resource, string $fallbackKey, int $id): string
    {
        $class = 'App\\Nova\\'.ucfirst($resource);
        $key   = class_exists($class) && method_exists($class, 'uriKey') ? $class::uriKey() : $fallbackKey;

        return url('/'.trim((string) config('nova.path'), '/').'/resources/'.$key.'/'.$id);
    }

    /**
     * Vizitatorii distincți din perioadă, numărați direct din evenimente, doar pentru nodurile afișate (o interogare pe dimensiune).
     *
     * @param  list<array<string, mixed>>  $nodes
     */
    private static function addVisitors(array &$nodes, CarbonImmutable $from, CarbonImmutable $to, string $device, string $visitor): void
    {
        if (! class_exists(InterestAggregator::class)) {
            return;
        }

        [$start, $end] = self::range($from, $to);
        $excluded      = InterestAggregator::commonAttributeValues();

        foreach (array_keys(self::LIMITS) as $dimension) {
            $keys = array_column(array_filter($nodes, fn (array $node): bool => $node['dimension'] === $dimension), 'key');

            if ($keys === []) {
                continue;
            }

            $query = DB::query()->fromSub(InterestAggregator::facts($dimension, $start, $end, [], $excluded), 'f')->whereIn('f.dim_key', $keys);

            if ($device !== 'all') {
                $query->where('f.device', $device);
            }

            if ($visitor !== 'all') {
                $query->where('f.visitor', $visitor);
            }

            $counts = $query->groupBy('f.dim_key')->selectRaw('f.dim_key, COUNT(DISTINCT f.visitor_id) AS visitors')->pluck('visitors', 'dim_key');

            foreach ($nodes as &$node) {
                if ($node['dimension'] === $dimension) {
                    $node['visitors'] = (int) ($counts[$node['key']] ?? 0);
                }
            }
            unset($node);
        }
    }

    /**
     * Scorurile pe 12 săptămâni (cea mai nouă ultima), până la ultima zi încheiată.
     *
     * @param  list<array<string, mixed>>  $nodes
     */
    private static function addWeekly(array &$nodes, CarbonImmutable $to, string $device, string $visitor): void
    {
        if ($nodes === []) {
            return;
        }

        $since = $to->subDays(self::WEEKS * 7 - 1);
        $week  = "FLOOR(DATEDIFF('{$to->toDateString()}', date) / 7)";
        $rows  = DB::table('kpi_daily_interests')
            ->whereBetween('date', [$since->toDateString(), $to->toDateString()])
            ->where('device', $device)->where('visitor_type', $visitor)
            ->where(function ($query) use ($nodes): void {
                foreach (self::keysByDimension($nodes) as $dimension => $keys) {
                    $query->orWhere(fn ($inner) => $inner->where('dimension', $dimension)->whereIn('dim_key', $keys));
                }
            })
            ->groupBy('dimension', 'dim_key')->groupByRaw($week)
            ->selectRaw("dimension, dim_key, {$week} AS wk, SUM(score) AS score")
            ->get();

        $weekly = [];

        foreach ($rows as $row) {
            $weekly[$row->dimension.':'.$row->dim_key][(int) $row->wk] = round((float) $row->score, 1);
        }

        foreach ($nodes as &$node) {
            $series = [];

            for ($week = self::WEEKS - 1; $week >= 0; $week--) {
                $series[] = $weekly[$node['id']][$week] ?? 0.0;
            }

            $node['weekly'] = $series;
        }
    }

    /**
     * @param  list<array<string, mixed>>  $nodes
     * @return array<string, list<string>>
     */
    private static function keysByDimension(array $nodes): array
    {
        $out = [];

        foreach ($nodes as $node) {
            $out[$node['dimension']][] = $node['key'];
        }

        return $out;
    }

    /**
     * Arcele: sesiunile (ultimele 30 de zile încheiate) în care apar două noduri afișate. Cel mult 5 noduri pe sesiune (cele cu
     * scorul cel mai mare în sesiune), cel puțin 2 sesiuni pe pereche. O pereche structurală nu se numără: când produsele care
     * dau un nod le dau și pe celălalt (produsul și propria categorie / brand / atribut), nu e interes, ci catalog.
     *
     * @param  list<array<string, mixed>>  $nodes
     * @return list<array{a: string, b: string, sessions: int}>
     */
    private static function links(array $nodes, CarbonImmutable $to, string $device, string $visitor): array
    {
        if (! class_exists(InterestAggregator::class)) {
            return [];
        }

        [$start, $end] = self::range($to->subDays(self::LINK_DAYS - 1), $to);
        $excluded      = InterestAggregator::commonAttributeValues();
        $union         = null;

        foreach (self::keysByDimension($nodes) as $dimension => $keys) {
            $query = DB::query()->fromSub(InterestAggregator::facts($dimension, $start, $end, [], $excluded), 'f')
                ->whereIn('f.dim_key', $keys)->whereNotNull('f.session_id')
                ->selectRaw('f.session_id, CONCAT(f.dimension, \':\', f.dim_key) AS nk, f.product_id, f.weight');

            if ($device !== 'all') {
                $query->where('f.device', $device);
            }

            if ($visitor !== 'all') {
                $query->where('f.visitor', $visitor);
            }

            $union = $union === null ? $query : $union->unionAll($query);
        }

        if ($union === null) {
            return [];
        }

        $sql = 'WITH u AS ('.$union->toSql().'),
            sp AS (SELECT DISTINCT session_id, nk, product_id FROM u),
            per AS (SELECT session_id, nk, SUM(weight) AS w FROM u GROUP BY session_id, nk),
            ranked AS (SELECT per.*, ROW_NUMBER() OVER (PARTITION BY session_id ORDER BY w DESC, nk) AS rn FROM per)
            SELECT a.nk AS a, b.nk AS b, COUNT(*) AS sessions FROM ranked a JOIN ranked b ON a.session_id = b.session_id AND a.nk < b.nk
            WHERE a.rn <= ? AND b.rn <= ?
              AND EXISTS (SELECT 1 FROM sp x WHERE x.session_id = a.session_id AND x.nk = a.nk
                          AND NOT EXISTS (SELECT 1 FROM sp y WHERE y.session_id = x.session_id AND y.nk = b.nk AND y.product_id = x.product_id))
              AND EXISTS (SELECT 1 FROM sp x WHERE x.session_id = b.session_id AND x.nk = b.nk
                          AND NOT EXISTS (SELECT 1 FROM sp y WHERE y.session_id = x.session_id AND y.nk = a.nk AND y.product_id = x.product_id))
            GROUP BY a.nk, b.nk HAVING COUNT(*) >= ? ORDER BY sessions DESC LIMIT 80';

        try {
            $rows = DB::select($sql, array_merge($union->getBindings(), [self::LINKS_PER_SESSION, self::LINKS_PER_SESSION, self::LINK_MIN_SESSIONS]));
        } catch (Throwable $e) {
            report($e);

            return [];
        }

        return array_map(fn ($row): array => ['a' => (string) $row->a, 'b' => (string) $row->b, 'sessions' => (int) $row->sessions], $rows);
    }

    /**
     * @param  list<array<string, mixed>>  $nodes
     * @return list<array<string, mixed>>
     */
    private static function movers(array $nodes, string $status): array
    {
        $picked = array_values(array_filter($nodes, fn (array $node): bool => $node['trend_status'] === $status && $node['trend'] !== null));
        usort($picked, fn (array $a, array $b): int => $status === 'up' ? $b['trend'] <=> $a['trend'] : $a['trend'] <=> $b['trend']);

        return array_map(
            fn (array $node): array => ['id' => $node['id'], 'label' => $node['label'], 'trend' => $node['trend'], 'weekly' => $node['weekly']],
            array_slice($picked, 0, 5),
        );
    }

    /**
     * Termenii căutați fără rezultat: numărul în perioadă și schimbarea față de perioada anterioară (null fără termen de comparație).
     *
     * @return list<array{term: string, searches: int, total_searches: int, trend: float|null}>
     */
    private static function searchTerms(CarbonImmutable $from, CarbonImmutable $to, CarbonImmutable $prevFrom, CarbonImmutable $prevTo, string $device, string $visitor): array
    {
        $current = DB::table('kpi_daily_interests')
            ->where('dimension', 'search')->where('device', $device)->where('visitor_type', $visitor)
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->groupBy('dim_key')->havingRaw('SUM(no_results) > 0')->orderByRaw('SUM(no_results) DESC')->limit(10)
            ->selectRaw('dim_key, MAX(label) AS label, SUM(no_results) AS no_results, SUM(searches) AS searches')->get();

        if ($current->isEmpty()) {
            return [];
        }

        $previous = DB::table('kpi_daily_interests')
            ->where('dimension', 'search')->where('device', $device)->where('visitor_type', $visitor)
            ->whereBetween('date', [$prevFrom->toDateString(), $prevTo->toDateString()])
            ->whereIn('dim_key', $current->pluck('dim_key'))
            ->groupBy('dim_key')->selectRaw('dim_key, SUM(no_results) AS no_results')->pluck('no_results', 'dim_key');

        return $current->map(function ($row) use ($previous): array {
            $before = (int) ($previous[$row->dim_key] ?? 0);

            return [
                'term'           => (string) $row->label,
                'searches'       => (int) $row->no_results,
                'total_searches' => (int) $row->searches,
                'trend'          => $before > 0 ? round(((int) $row->no_results - $before) / $before * 100, 1) : null,
            ];
        })->all();
    }

    /**
     * Constatările aplicației pentru utilizatorul curent (în afara cache-ului: depind de cine întreabă).
     *
     * @return list<array<string, mixed>>
     */
    private static function insights(): array
    {
        $user = Auth::user();

        if ($user === null || ! app()->bound(InterestInsightsProvider::class)) {
            return [];
        }

        try {
            return array_values(app(InterestInsightsProvider::class)->forUser($user));
        } catch (Throwable $e) {
            report($e);

            return [];
        }
    }
}
