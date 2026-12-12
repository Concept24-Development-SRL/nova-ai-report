<?php

namespace Concept24\NovaAiReport\Support;

use App\Modules\Kpi\Aggregators\InterestAggregator;
use App\Modules\Kpi\Support\InternalTraffic;
use Carbon\CarbonImmutable;
use Concept24\NovaAiReport\Contracts\InterestInsightsProvider;
use Concept24\NovaAiReport\Http\Support\DateRangeRequest;
use Concept24\NovaAiReport\Http\Support\KpiTables;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PDO;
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

    /** Sub această cotă în perioada anterioară procentul de creștere nu are sens (bază prea mică): interesul se arată „nou”. */
    public const MIN_BASELINE_SHARE = 0.01;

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
    public static function overview(int $days = 30, string $device = 'all', string $visitor = 'all', bool $lite = false, ?CarbonImmutable $to = null): array
    {
        [$days, $to] = self::window($days, $to);
        $device      = in_array($device, self::DEVICES, true) ? $device : 'all';
        $visitor     = in_array($visitor, self::VISITORS, true) ? $visitor : 'all';

        // Cardul de pe tablou (`lite`) afișează aceleași cifre ca fila „Interese” pe segmentul „Toate”: aceeași socoteală și
        // aceeași cheie de cache. O variantă ușoară (sesiuni din rollup-ul zilnic) dădea altă conversie medie a magazinului,
        // deci alt prag pentru „interes mare, conversie mică”.
        if ($lite) {
            [$device, $visitor, $lite] = ['all', 'all', false];
        }

        $key = 'nova-ai-report:interests:'.md5(implode('|', [$days, $device, $visitor, $to->toDateString(), app()->getLocale(), 'v4']));

        if (! KpiTables::interestsAvailable()) {
            $core = self::blank($days, $device, $visitor, $to, false);
        } elseif (($core = Cache::get($key)) === null) {
            $core = InterestDetails::locked($key, function () use ($key, $days, $device, $visitor, $to): array {
                if (($cached = Cache::get($key)) !== null) {
                    return $cached;
                }

                $core = self::compute($days, $device, $visitor, $to);
                $ttl  = ($core['partial'] ?? false) ? now()->addSeconds(60) : now()->addMinutes((int) config('nova-ai-report.interests.cache_minutes', 15));
                Cache::put($key, $core, $ttl);

                return $core;
            });
        }

        return $core + ['insights' => self::insights()];
    }

    /**
     * Detaliul unui interes (`dimensiune:cheie`): pâlnia, primele produse, sursele de trafic, județele și drumurile; la cerere, cu cache propriu.
     *
     * @return array<string, mixed>
     */
    public static function nodeDetail(string $nodeId, int $days = 30, string $device = 'all', string $visitor = 'all', ?CarbonImmutable $to = null): array
    {
        return InterestDetails::section('nodefull', $days, $device, $visitor, $nodeId, $to);
    }

    /**
     * Perioada analizată: `$days` zile care se încheie la `$to`. Fără `$to`, ultimele 7 / 30 / 90 de zile încheiate (până ieri:
     * cardul de pe tablou, Atlas, serverul MCP). Cu `$to`, perioada aleasă sus în Analist BI, de orice lungime până la
     * `DateRangeRequest::MAX_DAYS`; comparația rămâne perioada de aceeași lungime de dinainte.
     *
     * @return array{0: int, 1: CarbonImmutable}
     */
    public static function window(int $days, ?CarbonImmutable $to): array
    {
        if ($to === null) {
            return [in_array($days, self::DAYS, true) ? $days : 30, CarbonImmutable::today()->subDay()];
        }

        return [max(1, min($days, DateRangeRequest::MAX_DAYS)), $to->startOfDay()];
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
        $faded = [];

        foreach (self::LIMITS as $dimension => $limit) {
            $built = self::dimensionNodes($dimension, $limit, $rows[$dimension] ?? [], $prevRows[$dimension] ?? [], $trendOk);
            $nodes = array_merge($nodes, $built);

            if ($trendOk) {
                $faded = array_merge($faded, self::fadedNodes($dimension, $limit, $rows[$dimension] ?? [], $prevRows[$dimension] ?? [], $built));
            }
        }

        self::addVisitors($nodes, $from, $to, $device, $visitor);

        self::addWeekly($nodes, $to, $device, $visitor);
        self::addWeekly($faded, $to, $device, $visitor);
        $seasonal = self::addSeries($nodes, $days, $from, $to, $device, $visitor);

        $search     = self::searchTerms($from, $to, $prevFrom, $prevTo, $device, $visitor);
        $searchRows = $rows['search']     ?? [];
        $prevSearch = $prevRows['search'] ?? [];

        $totalScore = round(array_sum(array_column($rows['category'] ?? [], 'score')), 1);
        $noResults  = (int) array_sum(array_column($searchRows, 'no_results'));
        $prevNoRes  = (int) array_sum(array_column($prevSearch, 'no_results'));
        $conversion = $current['sessions'] > 0 ? round($current['purchases'] / $current['sessions'], 4) : 0.0;

        $payload['enough_data']  = $enough;
        $payload['trend_ok']     = $trendOk;
        $payload['lite']         = false;
        $payload['min_sessions'] = $min;
        $payload['seasonal']     = $seasonal;
        $payload['totals']       = [
            'sessions'   => $current['sessions'],
            'visitors'   => $current['visitors'],
            'score'      => $totalScore,
            'purchases'  => $current['purchases'],
            'searches'   => (int) array_sum(array_column($searchRows, 'searches')),
            'no_results' => $noResults,
            'conversion' => $conversion,
            'previous'   => [
                'sessions'   => $previous['sessions'],
                'visitors'   => $previous['visitors'],
                'purchases'  => $previous['purchases'],
                'no_results' => $prevNoRes,
                'conversion' => $previous['sessions'] > 0 ? round($previous['purchases'] / $previous['sessions'], 4) : 0.0,
            ],
        ];
        $payload['period'] = [
            'from'          => $from->toDateString(), 'to' => $to->toDateString(),
            'previous_from' => $prevFrom->toDateString(), 'previous_to' => $prevTo->toDateString(),
        ];
        $payload['nodes']      = $nodes;
        $links                 = $nodes === [] ? [] : self::links($nodes, $days, $to, $device, $visitor);
        $payload['partial']    = $links === null;
        $payload['links']      = $links ?? [];
        $payload['rising']     = self::movers($nodes, 'up');
        $payload['falling']    = self::fallingWithFaded($nodes, $faded);
        $payload['faded']      = array_slice(array_map(fn (array $n): array => self::mover($n) + ['dimension' => $n['dimension'], 'previous_share' => $n['previous_share']], $faded), 0, 8);
        $payload['no_results'] = $search;
        $payload['matrix']     = self::matrix($nodes, $conversion);
        $payload['story']      = self::story($nodes, $payload['matrix'], $payload['totals'], $trendOk);

        return $payload;
    }

    /**
     * Interesele categoriilor față de conversie; `opportunity` = interes peste jumătatea intervalului și conversie sub media magazinului.
     *
     * @param  list<array<string, mixed>>  $nodes
     * @return list<array<string, mixed>>
     */
    private static function matrix(array $nodes, float $shopConversion): array
    {
        $cats = array_values(array_filter($nodes, fn (array $node): bool => $node['dimension'] === 'category'));

        if ($cats === []) {
            return [];
        }

        $mid = (min(array_column($cats, 'interest')) + max(array_column($cats, 'interest'))) / 2;

        return array_map(fn (array $node): array => [
            'id'          => $node['id'], 'label' => $node['label'], 'interest' => $node['interest'], 'conversion' => $node['conversion'],
            'sessions'    => $node['sessions'],
            'opportunity' => $node['interest'] >= $mid && $node['conversion'] < $shopConversion && $node['sessions'] > 0,
        ], $cats);
    }

    /**
     * Cifrele „cu poveste” de la începutul filei.
     *
     * @param  list<array<string, mixed>>  $nodes
     * @param  list<array<string, mixed>>  $matrix
     * @param  array<string, mixed>  $totals
     * @return array<string, mixed>
     */
    private static function story(array $nodes, array $matrix, array $totals, bool $trendOk): array
    {
        $jump = null;

        foreach ($nodes as $node) {
            if ($node['trend_status'] === 'up' && $node['trend'] !== null && $node['previous_share'] >= self::MIN_BASELINE_SHARE && ($jump === null || $node['trend'] > $jump['trend'])) {
                $jump = ['id' => $node['id'], 'label' => $node['label'], 'trend' => $node['trend']];
            }
        }

        $opportunities = array_values(array_filter($matrix, fn (array $m): bool => $m['opportunity']));
        usort($opportunities, fn (array $a, array $b): int => $b['interest'] <=> $a['interest']);

        $prev = $totals['previous'];

        return [
            'jump'          => $jump,
            'opportunities' => ['count' => count($opportunities), 'names' => array_slice(array_column($opportunities, 'label'), 0, 3)],
            'unmet'         => [
                'count'    => $totals['no_results'], 'previous' => $prev['no_results'],
                'trend'    => $trendOk && $prev['no_results'] > 0 ? round(($totals['no_results'] - $prev['no_results']) / $prev['no_results'] * 100, 1) : null,
            ],
            'sessions'      => [
                'value'    => $totals['sessions'], 'previous' => $prev['sessions'],
                'change'   => $trendOk && $prev['sessions'] > 0 ? round(($totals['sessions'] - $prev['sessions']) / $prev['sessions'] * 100, 1) : null,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function blank(int $days, string $device, string $visitor, CarbonImmutable $to, bool $available): array
    {
        $from = $to->subDays($days - 1);

        return [
            'available'    => $available,
            'enough_data'  => false,
            'lite'         => false,
            'trend_ok'     => false,
            'min_sessions' => self::minSessions(),
            'seasonal'     => ['ready' => false, 'history_days' => 0],
            'days'         => $days,
            'device'       => $device,
            'visitor'      => $visitor,
            'period'       => [
                'from'          => $from->toDateString(), 'to' => $to->toDateString(),
                'previous_from' => $from->subDays($days)->toDateString(), 'previous_to' => $from->subDay()->toDateString(),
            ],
            'totals'     => [
                'sessions' => 0, 'visitors' => 0, 'score' => 0.0, 'purchases' => 0, 'searches' => 0, 'no_results' => 0, 'conversion' => 0.0,
                'previous' => ['sessions' => 0, 'visitors' => 0, 'purchases' => 0, 'no_results' => 0, 'conversion' => 0.0],
            ],
            'nodes'      => [], 'links' => [], 'rising' => [], 'falling' => [], 'faded' => [], 'no_results' => [], 'matrix' => [],
            'story'      => [
                'jump'  => null, 'opportunities' => ['count' => 0, 'names' => []],
                'unmet' => ['count' => 0, 'previous' => 0, 'trend' => null], 'sessions' => ['value' => 0, 'previous' => 0, 'change' => null],
            ],
        ];
    }

    public static function minSessions(): int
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

    public static function segment(Builder $query, string $device, string $visitor): Builder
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
    public static function range(CarbonImmutable $from, CarbonImmutable $to): array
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
                SUM(views) AS views, SUM(carts) AS carts, SUM(wishlist) AS wishlist, SUM(searches) AS searches, SUM(no_results) AS no_results')
            ->get();

        foreach ($rows as $row) {
            $out[$row->dimension][(string) $row->dim_key] = [
                'key'        => (string) $row->dim_key,
                'label'      => $row->label,
                'score'      => (float) $row->score,
                'sessions'   => (int) $row->sessions,
                'purchases'  => (int) $row->purchases,
                'views'      => (int) $row->views,
                'carts'      => (int) $row->carts,
                'wishlist'   => (int) $row->wishlist,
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
                'id'             => $dimension.':'.$key,
                'dimension'      => $dimension,
                'key'            => (string) $key,
                'label'          => $labels[$key]['label'],
                'group'          => $labels[$key]['group'] ?? null,
                'interest'       => 0,
                'share'          => round($share, 4),
                'previous_share' => round($prevShare, 4),
                'score'          => round($row['score'], 1),
                'views'          => $row['views'],
                'carts'          => $row['carts'],
                'wishlist'       => $row['wishlist'],
                'trend'          => $trend,
                'trend_status'   => $status,
                'sessions'       => $row['sessions'],
                'visitors'       => null,
                'purchases'      => $row['purchases'],
                'conversion'     => $row['sessions'] > 0 ? round($row['purchases'] / $row['sessions'], 4) : 0.0,
                'weekly'         => array_fill(0, self::WEEKS, 0.0),
                'series'         => [],
                'series_ly'      => null,
                'rising_weeks'   => 0,
                'url'            => $labels[$key]['url'],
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

        if ($prevShare < self::MIN_BASELINE_SHARE) {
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
    public static function labels(string $dimension, array $keys): array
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
                    $group = $pick($attrNames->get($value->attribute_id, collect()), 'name');

                    $out[(string) $value->id] = [
                        'label' => $group !== null && $group !== $name ? $group.': '.$name : $name,
                        'group' => $group,
                        'url'   => self::novaUrl('attribute', 'attributes', (int) $value->attribute_id),
                    ];
                }
            }
        }

        return $out;
    }

    public static function novaUrl(string $resource, string $fallbackKey, int $id): string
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

            $counts = $query->groupBy('f.dim_key')
                ->selectRaw("f.dim_key, COUNT(DISTINCT f.visitor_id) AS visitors, COUNT(DISTINCT f.session_id) AS sessions,
                    COUNT(DISTINCT CASE WHEN f.event_name = 'purchase' THEN f.order_id END) AS purchases")
                ->get()->keyBy('dim_key');

            foreach ($nodes as &$node) {
                if ($node['dimension'] === $dimension) {
                    $count            = $counts->get($node['key']);
                    $node['visitors'] = (int) ($count->visitors ?? 0);

                    if ($count !== null) {
                        $node['sessions']   = (int) $count->sessions;
                        $node['purchases']  = (int) $count->purchases;
                        $node['conversion'] = $node['sessions'] > 0 ? round($node['purchases'] / $node['sessions'], 4) : 0.0;
                    }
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

            $node['weekly']       = $series;
            $node['rising_weeks'] = self::risingWeeks($series);
        }
        unset($node);
    }

    /**
     * Câte săptămâni la rând (până la ultima) a crescut scorul, fiecare față de una cu scor pozitiv.
     *
     * @param  list<float>  $series  de la cea mai veche la cea mai nouă
     */
    private static function risingWeeks(array $series): int
    {
        $count = 0;

        for ($i = count($series) - 1; $i > 0; $i--) {
            if ($series[$i - 1] > 0 && $series[$i] > $series[$i - 1]) {
                $count++;
            } else {
                break;
            }
        }

        return $count;
    }

    /**
     * Seria perioadei pe nod: zilnică la 7 / 30 de zile, pe săptămâni (7 zile, ancorate la ultima zi) la 90. Cu cel puțin un an
     * de istoric, aceeași perioadă de acum 52 de săptămâni (aceleași zile ale săptămânii) pentru suprapunere.
     *
     * @param  list<array<string, mixed>>  $nodes
     * @return array{ready: bool, history_days: int, labels: list<string>, bucket: string}
     */
    private static function addSeries(array &$nodes, int $days, CarbonImmutable $from, CarbonImmutable $to, string $device, string $visitor): array
    {
        $weekly = $days > 30;
        $oldest = DB::table('kpi_daily_interests')->min('date');
        $span   = $oldest ? (int) CarbonImmutable::parse($oldest)->diffInDays($to) + 1 : 0;
        $ready  = $oldest !== null && CarbonImmutable::parse($oldest)->lte($from->subDays(364));
        $count  = $weekly ? (int) ceil($days / 7) : $days;
        $labels = [];

        for ($i = 0; $i < $count; $i++) {
            $labels[] = $weekly ? $to->subDays(($count - 1 - $i) * 7 + 6)->max($from)->toDateString() : $from->addDays($i)->toDateString();
        }

        $meta = ['ready' => $ready, 'history_days' => $span, 'labels' => $labels, 'bucket' => $weekly ? 'week' : 'day'];

        if ($nodes === []) {
            return $meta;
        }

        $build = function (CarbonImmutable $start, CarbonImmutable $end) use ($nodes, $device, $visitor, $weekly, $count): array {
            $bucket = $weekly ? "FLOOR(DATEDIFF('{$end->toDateString()}', date) / 7)" : 'DATEDIFF(date, \''.$start->toDateString().'\')';
            $rows   = DB::table('kpi_daily_interests')
                ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
                ->where('device', $device)->where('visitor_type', $visitor)
                ->where(function ($query) use ($nodes): void {
                    foreach (self::keysByDimension($nodes) as $dimension => $keys) {
                        $query->orWhere(fn ($inner) => $inner->where('dimension', $dimension)->whereIn('dim_key', $keys));
                    }
                })
                ->groupBy('dimension', 'dim_key')->groupByRaw($bucket)
                ->selectRaw("dimension, dim_key, {$bucket} AS b, SUM(score) AS score")->get();

            $out = [];

            foreach ($rows as $row) {
                $index = $weekly ? $count - 1 - (int) $row->b : (int) $row->b;

                if ($index >= 0 && $index < $count) {
                    $out[$row->dimension.':'.$row->dim_key][$index] = round((float) $row->score, 1);
                }
            }

            return $out;
        };

        $current = $build($from, $to);
        $past    = $ready ? $build($from->subDays(364), $to->subDays(364)) : [];

        foreach ($nodes as &$node) {
            $node['series'] = array_map(fn (int $i): float => $current[$node['id']][$i] ?? 0.0, range(0, $count - 1));

            if ($ready) {
                $node['series_ly'] = array_map(fn (int $i): float => $past[$node['id']][$i] ?? 0.0, range(0, $count - 1));
            }
        }
        unset($node);

        return $meta;
    }

    /**
     * Interesele din topul perioadei anterioare care au ieșit din top: nu mai sunt noduri, dar nu trebuie să dispară pe tăcute.
     *
     * @param  array<string, array<string, mixed>>  $rows
     * @param  array<string, array<string, mixed>>  $previous
     * @param  list<array<string, mixed>>  $built
     * @return list<array<string, mixed>>
     */
    private static function fadedNodes(string $dimension, int $limit, array $rows, array $previous, array $built): array
    {
        if ($previous === []) {
            return [];
        }

        uasort($previous, fn (array $a, array $b): int => $b['score'] <=> $a['score']);

        $shown     = array_column($built, 'key');
        $prevTotal = array_sum(array_column($previous, 'score'));
        $total     = array_sum(array_column($rows, 'score'));
        $keys      = array_values(array_diff(array_slice(array_keys($previous), 0, $limit), $shown));
        $labels    = self::labels($dimension, $keys);
        $out       = [];

        foreach ($keys as $key) {
            if (! isset($labels[$key]) || $prevTotal <= 0 || $previous[$key]['score'] <= 0) {
                continue;
            }

            $prevShare = $previous[$key]['score']                                / $prevTotal;
            $share     = $total > 0 && isset($rows[$key]) ? $rows[$key]['score'] / $total : 0.0;

            $out[] = [
                'id'     => $dimension.':'.$key, 'dimension' => $dimension, 'key' => (string) $key, 'label' => $labels[$key]['label'],
                'trend'  => round(($share - $prevShare) / $prevShare * 100, 1), 'previous_share' => round($prevShare, 4),
                'weekly' => array_fill(0, self::WEEKS, 0.0), 'dropped' => true,
            ];
        }

        usort($out, fn (array $a, array $b): int => $a['trend'] <=> $b['trend']);

        return $out;
    }

    /**
     * Cele mai mari scăderi: nodurile în scădere și cele ieșite din top, la un loc.
     *
     * @param  list<array<string, mixed>>  $nodes
     * @param  list<array<string, mixed>>  $faded
     * @return list<array<string, mixed>>
     */
    private static function fallingWithFaded(array $nodes, array $faded): array
    {
        $all = array_merge(
            array_values(array_filter($nodes, fn (array $node): bool => $node['trend_status'] === 'down' && $node['trend'] !== null)),
            $faded,
        );
        usort($all, fn (array $a, array $b): int => $a['trend'] <=> $b['trend']);

        return array_map(fn (array $node): array => self::mover($node) + ['dropped' => (bool) ($node['dropped'] ?? false)], array_slice($all, 0, 5));
    }

    /**
     * @param  array<string, mixed>  $node
     * @return array<string, mixed>
     */
    private static function mover(array $node): array
    {
        return ['id' => $node['id'], 'label' => $node['label'], 'trend' => $node['trend'], 'weekly' => $node['weekly']];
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
     * Arcele: sesiunile din perioadă (cel mult ultimele 30 de zile ale ei: interogarea citește evenimentele brute) în care apar două noduri afișate. Cel mult 5 noduri pe sesiune (cele cu
     * scorul cel mai mare în sesiune), cel puțin 2 sesiuni pe pereche. O pereche structurală nu se numără: când produsele care
     * dau un nod le dau și pe celălalt (produsul și propria categorie / brand / atribut), nu e interes, ci catalog.
     *
     * @param  list<array<string, mixed>>  $nodes
     * @return list<array{a: string, b: string, sessions: int}>|null null când interogarea a eșuat (rezultatul nu se ține în cache decât 60 de secunde)
     */
    private static function links(array $nodes, int $days, CarbonImmutable $to, string $device, string $visitor): ?array
    {
        if (! class_exists(InterestAggregator::class)) {
            return [];
        }

        [$start, $end] = self::range($to->subDays(min($days, self::LINK_DAYS) - 1), $to);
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

        $sql = 'WITH u AS ('.$union->toSql().')
            SELECT session_id, nk, product_id, SUM(w) OVER (PARTITION BY session_id, nk) AS kw
            FROM (SELECT session_id, nk, product_id, SUM(weight) AS w FROM u GROUP BY session_id, nk, product_id) g
            ORDER BY session_id';

        $pairs = [];
        $keys  = [];
        $cur   = null;

        $flush = function () use (&$keys, &$pairs): void {
            if (count($keys) >= 2) {
                uksort($keys, fn ($x, $y): int => [-$keys[$x]['w'], $x] <=> [-$keys[$y]['w'], $y]);
                $top = array_slice(array_keys($keys), 0, self::LINKS_PER_SESSION);
                sort($top, SORT_STRING);

                for ($i = 0, $n = count($top); $i < $n; $i++) {
                    for ($j = $i + 1; $j < $n; $j++) {
                        $a = $keys[$top[$i]];
                        $b = $keys[$top[$j]];

                        if (($a['null'] || array_diff_key($a['p'], $b['p']) !== []) && ($b['null'] || array_diff_key($b['p'], $a['p']) !== [])) {
                            $pair         = $top[$i]."\t".$top[$j];
                            $pairs[$pair] = ($pairs[$pair] ?? 0) + 1;
                        }
                    }
                }
            }

            $keys = [];
        };

        $pdo      = DB::connection()->getPdo();
        $buffered = null;

        try {
            // MySQL aduce implicit tot rezultatul în memoria PHP; aici se citește rând cu rând (rândurile sunt ordonate pe sesiune).
            if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
                $buffered = (bool) $pdo->getAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY);
                $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
            }

            foreach (DB::cursor($sql, $union->getBindings()) as $row) {
                if ($cur !== null && $row->session_id !== $cur) {
                    $flush();
                }

                $cur              = $row->session_id;
                $keys[$row->nk] ??= ['null' => false, 'p' => [], 'w' => (float) $row->kw];

                if ($row->product_id === null) {
                    $keys[$row->nk]['null'] = true;
                } else {
                    $keys[$row->nk]['p'][$row->product_id] = 1;
                }
            }

            $flush();
        } catch (Throwable $e) {
            report($e);

            return null;
        } finally {
            if ($buffered !== null) {
                $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, $buffered);
            }
        }

        $pairs = array_filter($pairs, fn (int $sessions): bool => $sessions >= self::LINK_MIN_SESSIONS);
        arsort($pairs);

        $out = [];

        foreach (array_slice($pairs, 0, 80, true) as $pair => $sessions) {
            [$a, $b] = explode("\t", $pair);
            $out[]   = ['a' => $a, 'b' => $b, 'sessions' => $sessions];
        }

        return $out;
    }

    /**
     * @param  list<array<string, mixed>>  $nodes
     * @return list<array<string, mixed>>
     */
    private static function movers(array $nodes, string $status): array
    {
        $picked = array_values(array_filter($nodes, fn (array $node): bool => $node['trend_status'] === $status && $node['trend'] !== null));
        usort($picked, fn (array $a, array $b): int => $status === 'up' ? $b['trend'] <=> $a['trend'] : $a['trend'] <=> $b['trend']);

        return array_map(fn (array $node): array => self::mover($node), array_slice($picked, 0, 5));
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
