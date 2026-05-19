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

        $totals = KpiDailyProduct::query()
            ->whereBetween('date', [$fromDate, $toDate])
            ->selectRaw('
                SUM(views)        AS total_views,
                SUM(add_to_carts) AS total_add_to_carts,
                SUM(purchases)    AS total_purchases,
                SUM(revenue)      AS total_revenue
            ')
            ->first();

        $totalViews     = (int) ($totals->total_views ?? 0);
        $totalCarts     = (int) ($totals->total_add_to_carts ?? 0);
        $totalPurchases = (int) ($totals->total_purchases ?? 0);
        $totalRevenue   = round((float) ($totals->total_revenue ?? 0), 2);
        $avgConversion  = $totalViews > 0 ? round($totalPurchases / $totalViews * 100, 4) : 0.0;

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
            'kpis'    => [
                'total_views'          => $totalViews,
                'total_add_to_carts'   => $totalCarts,
                'total_purchases'      => $totalPurchases,
                'total_revenue'        => $totalRevenue,
                'avg_conversion_rate'  => $avgConversion,
            ],
            'top_viewed'     => $topViewed,
            'top_revenue'    => $topRevenue,
            'top_wishlisted' => $topWishlisted,
            'low_performers' => $lowPerformers,
        ]);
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
