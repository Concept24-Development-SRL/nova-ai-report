<?php

namespace Concept24\NovaAiReport\Http\Controllers;

use App\Modules\Kpi\Models\KpiDailyProduct;
use App\Modules\Kpi\Support\ListPerformance;
use Carbon\Carbon;
use Concept24\NovaAiReport\Http\Support\DateRangeRequest;
use Concept24\NovaAiReport\Http\Support\KpiQuery;
use Concept24\NovaAiReport\Http\Support\Segment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class ProductsController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        ['from' => $from, 'to' => $to, 'compare_from' => $compareFrom, 'compare_to' => $compareTo] = DateRangeRequest::parse($request);

        $fromDate = $from->toDateString();
        $toDate   = $to->toDateString();

        $current  = $this->totals($fromDate, $toDate);
        $previous = $this->totals($compareFrom->toDateString(), $compareTo->toDateString());

        // Top 20 by views
        $topViewedRows  = $this->productRanking($fromDate, $toDate, 'SUM(views) DESC', 20);
        $topRevenueRows = $this->productRanking($fromDate, $toDate, 'SUM(revenue) DESC', 20);

        // Top 10 by wishlist
        $topWishlistedRows = KpiDailyProduct::query()
            ->whereBetween('date', [$fromDate, $toDate])
            ->selectRaw('
                product_id,
                SUM(views)           AS views,
                SUM(add_to_carts)    AS add_to_carts,
                SUM(add_to_wishlist) AS add_to_wishlist,
                SUM(purchases)       AS purchases,
                SUM(revenue)         AS revenue
            ')
            ->groupBy('product_id')
            ->orderByRaw('SUM(add_to_wishlist) DESC')
            ->limit(10)
            ->get();

        // Low performers: many views, zero purchases
        $lowPerformerRows = KpiDailyProduct::query()
            ->whereBetween('date', [$fromDate, $toDate])
            ->selectRaw('
                product_id,
                SUM(views)        AS views,
                SUM(add_to_carts) AS add_to_carts,
                SUM(purchases)    AS purchases
            ')
            ->groupBy('product_id')
            ->havingRaw('SUM(purchases) = 0 AND SUM(views) > 0')
            ->orderByRaw('SUM(views) DESC')
            ->limit(10)
            ->get();

        // Collect all product IDs and attempt to resolve names
        $allIds = collect()
            ->merge($topViewedRows->pluck('product_id'))
            ->merge($topRevenueRows->pluck('product_id'))
            ->merge($topWishlistedRows->pluck('product_id'))
            ->merge($lowPerformerRows->pluck('product_id'))
            ->unique()
            ->filter()
            ->values()
            ->all();

        $names = $this->resolveProductNames($allIds);

        $topViewed = $topViewedRows->map(fn ($row) => [
            'product_id'   => (int) $row->product_id,
            'product_name' => $names[$row->product_id] ?? null,
            'views'        => (int) $row->views,
            'add_to_carts' => (int) $row->add_to_carts,
            'purchases'    => (int) $row->purchases,
            'revenue'      => round((float) $row->revenue, 2),
        ])->values()->all();

        $topRevenue = $topRevenueRows->map(fn ($row) => [
            'product_id'   => (int) $row->product_id,
            'product_name' => $names[$row->product_id] ?? null,
            'views'        => (int) $row->views,
            'add_to_carts' => (int) $row->add_to_carts,
            'purchases'    => (int) $row->purchases,
            'revenue'      => round((float) $row->revenue, 2),
        ])->values()->all();

        $topWishlisted = $topWishlistedRows->map(fn ($row) => [
            'product_id'      => (int) $row->product_id,
            'product_name'    => $names[$row->product_id] ?? null,
            'views'           => (int) $row->views,
            'add_to_carts'    => (int) $row->add_to_carts,
            'add_to_wishlist' => (int) $row->add_to_wishlist,
            'purchases'       => (int) $row->purchases,
            'revenue'         => round((float) $row->revenue, 2),
        ])->values()->all();

        $lowPerformers = $lowPerformerRows->map(fn ($row) => [
            'product_id'   => (int) $row->product_id,
            'product_name' => $names[$row->product_id] ?? null,
            'views'        => (int) $row->views,
            'add_to_carts' => (int) $row->add_to_carts,
            'purchases'    => (int) $row->purchases,
        ])->values()->all();

        return response()->json([
            'period'  => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'compare' => ['from' => $compareFrom->toDateString(), 'to' => $compareTo->toDateString()],
            'kpis'    => collect([
                'total_views'         => 'views',
                'total_add_to_carts'  => 'carts',
                'total_purchases'     => 'purchases',
                'total_revenue'       => 'revenue',
                'avg_conversion_rate' => 'conversion',
            ])->map(fn (string $key) => [
                'current'   => $current[$key],
                'previous'  => $previous[$key],
                'delta_pct' => DateRangeRequest::delta((float) $current[$key], (float) $previous[$key]),
            ])->all(),
            'top_viewed'       => $topViewed,
            'top_revenue'      => $topRevenue,
            'top_wishlisted'   => $topWishlisted,
            'low_performers'   => $lowPerformers,
            'list_performance' => $this->listPerformance($from, $to, $compareFrom, $compareTo),
        ]);
    }

    /** Produse cu cel puțin atâtea apariții în liste intră în „văzute mult, apăsate puțin”. */
    private const IGNORED_MIN_IMPRESSIONS = 10;

    /** Rata de click (%) sub care un produs văzut des e „apăsat puțin” (aceeași regulă ca la benzile ignorate). */
    private const IGNORED_MAX_CLICK_RATE = 2;

    /**
     * „Rata de click în liste”: pe produs, de câte ori a apărut în liste (văzut, nu doar încărcat), clickurile și poziția medie.
     * Din rollup-ul zilnic; cu un segment activ, direct din evenimente (rollup-ul nu are dispozitiv / sursă). Fără coloanele
     * rollup-ului (migrare neexecutată), blocul lipsește (`available: false`).
     *
     * @return array<string, mixed>
     */
    private function listPerformance(Carbon $from, Carbon $to, Carbon $compareFrom, Carbon $compareTo): array
    {
        $segmented = Segment::current()->active();
        $available = Schema::hasTable('kpi_daily_products') && Schema::hasColumn('kpi_daily_products', 'list_impressions')
                                                            && (! $segmented || Schema::hasTable('kpi_events'));

        if (! $available) {
            return ['available' => false, 'segmented' => $segmented];
        }

        $rows     = $this->listRows($from, $to, $segmented);
        $previous = $this->listRows($compareFrom, $compareTo, $segmented);

        $sum  = fn (Collection $set, string $key): int => (int) $set->sum($key);
        $rate = fn (int|float $clicks, int|float $impressions): ?float => $impressions > 0 ? round($clicks / $impressions * 100, 2) : null;

        $cur               = ['impressions' => $sum($rows, 'impressions'), 'clicks' => $sum($rows, 'clicks')];
        $prv               = ['impressions' => $sum($previous, 'impressions'), 'clicks' => $sum($previous, 'clicks')];
        $cur['click_rate'] = $rate($cur['clicks'], $cur['impressions']) ?? 0.0;
        $prv['click_rate'] = $rate($prv['clicks'], $prv['impressions']) ?? 0.0;

        $ranked = $rows->sortByDesc('impressions');
        $ids    = $ranked->take(20)->pluck('product_id')
            ->merge($rows->where('impressions', '>=', self::IGNORED_MIN_IMPRESSIONS)->where('click_rate', '<', self::IGNORED_MAX_CLICK_RATE)->sortBy([['click_rate', 'asc'], ['impressions', 'desc']])->take(10)->pluck('product_id'))
            ->unique()->values()->all();
        $names = $this->resolveProductNames($ids);

        $present = fn ($row): array => [
            'product_id'   => (int) $row['product_id'],
            'product_name' => $names[$row['product_id']] ?? null,
            'impressions'  => (int) $row['impressions'],
            'clicks'       => (int) $row['clicks'],
            'click_rate'   => $row['click_rate'],
            'avg_position' => $row['avg_position'],
        ];

        return [
            'available' => true,
            'segmented' => $segmented,
            'kpis'      => collect($cur)->map(fn ($value, string $key) => [
                'current'   => $value,
                'previous'  => $prv[$key],
                'delta_pct' => DateRangeRequest::delta((float) $value, (float) $prv[$key]),
            ])->all(),
            'products' => $ranked->take(20)->map($present)->values()->all(),
            'ignored'  => $rows->where('impressions', '>=', self::IGNORED_MIN_IMPRESSIONS)->where('click_rate', '<', self::IGNORED_MAX_CLICK_RATE)->sortBy([['click_rate', 'asc'], ['impressions', 'desc']])->take(10)->map($present)->values()->all(),
            'by_list'  => Schema::hasTable('kpi_events') ? $this->listsBreakdown($from, $to) : [],
        ];
    }

    /**
     * Per produs, în interval: `product_id`, `impressions`, `clicks`, `click_rate` (%), `avg_position`. Doar produsele văzute în liste.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function listRows(Carbon $from, Carbon $to, bool $segmented): Collection
    {
        if ($segmented) {
            $range = ["{$from->toDateString()} 00:00:00", "{$to->toDateString()} 23:59:59.999"];

            $impressions = ListPerformance::impressions(KpiQuery::events(segment: true)->whereBetween('created_at', $range))->keyBy('product_id');
            $clicks      = ListPerformance::clicks(KpiQuery::events(segment: true)->whereBetween('created_at', $range))
                ->selectRaw('product_id, COUNT(*) AS clicks')->groupBy('product_id')->pluck('clicks', 'product_id');

            $source = $impressions->map(fn ($row) => (object) [
                'product_id'   => $row->product_id,
                'impressions'  => $row->impressions,
                'clicks'       => $clicks[$row->product_id] ?? 0,
                'avg_position' => $row->avg_position,
            ]);
        } else {
            $source = KpiDailyProduct::query()
                ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
                ->selectRaw('product_id, SUM(list_impressions) AS impressions, SUM(list_clicks) AS clicks, SUM(avg_list_position * list_impressions) / NULLIF(SUM(list_impressions), 0) AS avg_position')
                ->groupBy('product_id')
                ->havingRaw('SUM(list_impressions) > 0')
                ->get();
        }

        return $source->map(fn ($row): array => [
            'product_id'   => (int) $row->product_id,
            'impressions'  => (int) $row->impressions,
            'clicks'       => (int) $row->clicks,
            'click_rate'   => (int) $row->impressions > 0 ? round((int) $row->clicks / (int) $row->impressions * 100, 2) : null,
            'avg_position' => $row->avg_position !== null ? round((float) $row->avg_position, 1) : null,
        ])->values();
    }

    /**
     * Defalcare pe tipul listei (categorie / căutare / bandă): produse văzute, clickuri, rata de click. Din evenimente, cu segmentul curent.
     *
     * @return array<int, array{list: string, impressions: int, clicks: int, click_rate: float|null}>
     */
    private function listsBreakdown(Carbon $from, Carbon $to): array
    {
        $range = ["{$from->toDateString()} 00:00:00", "{$to->toDateString()} 23:59:59.999"];

        $seen = KpiQuery::events(segment: true)
            ->where('event_name', 'view_item_list')
            ->whereBetween('created_at', $range)
            ->whereNotNull('params')
            ->selectRaw("params->>'$.list' AS list, SUM(JSON_LENGTH(params, '$.items')) AS impressions")
            ->groupByRaw("params->>'$.list'")
            ->pluck('impressions', 'list');

        $clicks = ListPerformance::clicks(KpiQuery::events(segment: true)->whereBetween('created_at', $range))
            ->selectRaw("CASE event_name WHEN 'select_item' THEN 'category' WHEN 'search_result_click' THEN 'search' ELSE 'band' END AS list, COUNT(*) AS clicks")
            ->groupByRaw("CASE event_name WHEN 'select_item' THEN 'category' WHEN 'search_result_click' THEN 'search' ELSE 'band' END")
            ->pluck('clicks', 'list');

        return collect(['category', 'search', 'band'])
            ->map(fn (string $list): array => [
                'list'        => $list,
                'impressions' => (int) ($seen[$list] ?? 0),
                'clicks'      => (int) ($clicks[$list] ?? 0),
                'click_rate'  => ($seen[$list] ?? 0) > 0 ? round(($clicks[$list] ?? 0) / $seen[$list] * 100, 2) : null,
            ])
            ->filter(fn (array $row): bool => $row['impressions'] > 0 || $row['clicks'] > 0)
            ->values()
            ->all();
    }

    /** @return array{views: int, carts: int, purchases: int, revenue: float, conversion: float} */
    private function totals(string $from, string $to): array
    {
        $row = KpiDailyProduct::query()
            ->whereBetween('date', [$from, $to])
            ->selectRaw('
                SUM(views)        AS total_views,
                SUM(add_to_carts) AS total_add_to_carts,
                SUM(purchases)    AS total_purchases,
                SUM(revenue)      AS total_revenue
            ')
            ->first();

        $views     = (int) ($row->total_views ?? 0);
        $purchases = (int) ($row->total_purchases ?? 0);

        return [
            'views'      => $views,
            'carts'      => (int) ($row->total_add_to_carts ?? 0),
            'purchases'  => $purchases,
            'revenue'    => round((float) ($row->total_revenue ?? 0), 2),
            'conversion' => $views > 0 ? round($purchases / $views * 100, 4) : 0.0,
        ];
    }

    private function productRanking(string $from, string $to, string $orderBy, int $limit): Collection
    {
        return KpiDailyProduct::query()
            ->whereBetween('date', [$from, $to])
            ->selectRaw('
                product_id,
                SUM(views)        AS views,
                SUM(add_to_carts) AS add_to_carts,
                SUM(purchases)    AS purchases,
                SUM(revenue)      AS revenue
            ')
            ->groupBy('product_id')
            ->orderByRaw($orderBy)
            ->limit($limit)
            ->get();
    }

    /**
     * @param  array<int>  $ids
     * @return array<int, string>
     */
    private function resolveProductNames(array $ids): array
    {
        if (empty($ids)) {
            return [];
        }

        try {
            /** @var class-string $productClass */
            $productClass = 'App\\Modules\\Catalog\\Models\\Product';

            if (! class_exists($productClass)) {
                return [];
            }

            return $productClass::whereIn('id', $ids)->get()->mapWithKeys(fn ($p) => [$p->id => $p->title])->all();
        } catch (\Throwable) {
            return [];
        }
    }
}
