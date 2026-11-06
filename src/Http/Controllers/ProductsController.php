<?php

namespace Concept24\NovaAiReport\Http\Controllers;

use App\Modules\Kpi\Models\KpiDailyProduct;
use Concept24\NovaAiReport\Http\Support\DateRangeRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Collection;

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
            'top_viewed'     => $topViewed,
            'top_revenue'    => $topRevenue,
            'top_wishlisted' => $topWishlisted,
            'low_performers' => $lowPerformers,
        ]);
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
