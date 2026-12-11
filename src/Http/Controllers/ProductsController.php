<?php

namespace Concept24\NovaAiReport\Http\Controllers;

use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductItem;
use App\Modules\Catalog\Models\ProductItemStockAlert;
use App\Modules\Kpi\Models\KpiDailyProduct;
use App\Modules\Kpi\Support\ListPerformance;
use Carbon\Carbon;
use Concept24\NovaAiReport\Http\Support\DateRangeRequest;
use Concept24\NovaAiReport\Http\Support\KpiQuery;
use Concept24\NovaAiReport\Http\Support\Segment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProductsController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        ['from' => $from, 'to' => $to, 'compare_from' => $compareFrom, 'compare_to' => $compareTo] = DateRangeRequest::parse($request);

        $fromDate = $from->toDateString();
        $toDate   = $to->toDateString();

        $current  = $this->totals($fromDate, $toDate);
        $previous = $this->totals($compareFrom->toDateString(), $compareTo->toDateString());

        $rankings = [
            'top_viewed'     => $this->rollup($fromDate, $toDate)->orderByRaw('SUM(views) DESC')->limit(20)->get(),
            'top_revenue'    => $this->rollup($fromDate, $toDate)->orderByRaw('SUM(revenue) DESC')->limit(20)->get(),
            'top_wishlisted' => $this->rollup($fromDate, $toDate)->orderByRaw('SUM(add_to_wishlist) DESC')->limit(10)->get(),
            // Low performers: many views, zero purchases
            'low_performers' => $this->rollup($fromDate, $toDate)->havingRaw('SUM(purchases) = 0 AND SUM(views) > 0')->orderByRaw('SUM(views) DESC')->limit(10)->get(),
            'awaited'        => $this->awaitedRanking($fromDate, $toDate, 10),
        ];

        $ids   = collect($rankings)->flatten(1)->pluck('product_id')->filter()->unique()->values()->all();
        $names = $this->resolveProductNames($ids);
        $stock = $this->stockFacts($ids);

        $present = fn ($row): array => [
            'product_id'      => (int) $row->product_id,
            'product_name'    => $names[$row->product_id] ?? null,
            'views'           => (int) $row->views,
            'add_to_carts'    => (int) $row->add_to_carts,
            'add_to_wishlist' => (int) $row->add_to_wishlist,
            'purchases'       => (int) $row->purchases,
            'revenue'         => round((float) $row->revenue, 2),
            'stock_alerts'    => (int) ($stock['alerts'][$row->product_id] ?? 0),
            'stock'           => isset($stock['stock'][$row->product_id]) ? (int) $stock['stock'][$row->product_id] : null,
        ];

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
            ...collect($rankings)->map(fn (Collection $rows): array => $rows->map($present)->values()->all())->all(),
            'list_performance' => $this->listPerformance($from, $to, $compareFrom, $compareTo),
        ]);
    }

    /**
     * Exportul produselor (CSV, ca exportul intereselor): comenzile, bucățile, valoarea și favoritele din interval, stocul și
     * alertele de acum. Intră produsele cu activitate în interval, cu stoc sau cu clienți care așteaptă revenirea în stoc.
     */
    public function export(Request $request): StreamedResponse
    {
        ['from' => $from, 'to' => $to] = DateRangeRequest::parse($request);

        $sales = $this->rollup($from->toDateString(), $to->toDateString())->get()->keyBy('product_id');
        $facts = $this->stockFacts();
        $value = $this->stockValues();
        $ids   = $sales->keys()->merge($facts['stock']->filter(fn ($quantity) => $quantity > 0)->keys())->merge($facts['alerts']->keys())->unique();

        $rows = $ids->chunk(1000)
            ->flatMap(fn (Collection $chunk) => Product::query()->with(['translations', 'category.translations', 'category.parent.translations'])->whereIn('id', $chunk->all())->get())
            ->map(function (Product $product) use ($sales, $facts, $value): array {
                $sale     = $sales[$product->id] ?? null;
                $category = $product->category;

                return [
                    'name'        => (string) $product->title,
                    'category'    => (string) ($category?->parent?->title ?? $category?->title ?? ''),
                    'subcategory' => $category?->parent ? (string) $category->title : '',
                    'orders'      => (int) ($sale->purchases ?? 0),
                    'units'       => (int) ($sale->units_sold ?? 0),
                    'revenue'     => round((float) ($sale->revenue ?? 0), 2),
                    'alerts'      => (int) ($facts['alerts'][$product->id] ?? 0),
                    'wishlist'    => (int) ($sale->add_to_wishlist ?? 0),
                    'stock'       => (int) ($facts['stock'][$product->id] ?? 0),
                    'stock_value' => round($value[$product->id] ?? 0, 2),
                ];
            })
            ->sortBy([['units', 'desc'], ['revenue', 'desc'], ['name', 'asc']]);

        return response()->streamDownload(function () use ($rows): void {
            $out    = fopen('php://output', 'w');
            $safe   = fn (string $v): string => preg_match('/^[=+\-@\t\r]/', $v) ? "'".$v : $v;
            $amount = fn (float $v): string => str_replace('.', ',', (string) $v);

            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Produs', 'Categorie', 'Subcategorie', 'Comenzi', 'Bucăți vândute', 'Valoare comenzi', 'Alerte stoc (clienți care așteaptă)', 'Adăugări la favorite', 'Stoc (buc.)', 'Valoare stoc'], ';', escape: '');

            foreach ($rows as $row) {
                fputcsv($out, [
                    $safe($row['name']), $safe($row['category']), $safe($row['subcategory']), $row['orders'], $row['units'], $amount($row['revenue']),
                    $row['alerts'], $row['wishlist'], $row['stock'], $amount($row['stock_value']),
                ], ';', escape: '');
            }

            fclose($out);
        }, "produse-{$from->toDateString()}-{$to->toDateString()}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Produse cu cel puțin atâtea afișări în liste intră în „Multe afișări, puține clickuri”. */
    private const IGNORED_MIN_IMPRESSIONS = 10;

    /** Rata de click (%) sub care un produs afișat des are „puține clickuri” (aceeași regulă ca la benzile afișate des, cu puține clickuri). */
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

    /** Totalurile pe produs din rollup-ul zilnic, în interval (fără ordine și limită). */
    private function rollup(string $from, string $to): Builder
    {
        return KpiDailyProduct::query()
            ->whereBetween('date', [$from, $to])
            ->selectRaw('
                product_id,
                SUM(views)           AS views,
                SUM(add_to_carts)    AS add_to_carts,
                SUM(add_to_wishlist) AS add_to_wishlist,
                SUM(purchases)       AS purchases,
                SUM(units_sold)      AS units_sold,
                SUM(revenue)         AS revenue
            ')
            ->groupBy('product_id');
    }

    /**
     * Produsele cu cei mai mulți clienți care așteaptă revenirea în stoc (alertele încă netrimise), cu cifrele lor din interval.
     *
     * @return Collection<int, object>
     */
    private function awaitedRanking(string $from, string $to, int $limit): Collection
    {
        $ids  = $this->waitingAlerts()->orderByDesc('alerts')->limit($limit)->pluck('product_id')->all();
        $rows = $this->rollup($from, $to)->whereIn('product_id', $ids)->get()->keyBy('product_id');

        return collect($ids)->map(fn ($id) => $rows[$id] ?? (object) [
            'product_id' => $id, 'views' => 0, 'add_to_carts' => 0, 'add_to_wishlist' => 0, 'purchases' => 0, 'units_sold' => 0, 'revenue' => 0,
        ]);
    }

    /** Alertele de stoc încă netrimise (cele trimise se șterg), numărate pe produs. */
    private function waitingAlerts(): Builder
    {
        return ProductItemStockAlert::query()
            ->join('site_products_items', 'site_products_items.id', '=', 'site_products_items_stock_alerts.product_item_id')
            ->whereNull('site_products_items.deleted_at')
            ->groupBy('site_products_items.product_id')
            ->selectRaw('site_products_items.product_id, COUNT(*) AS alerts');
    }

    /**
     * Stocul de acum (suma variantelor) și alertele care așteaptă, pe produs. Fără `$ids`: toate produsele.
     *
     * @param  array<int>|null  $ids
     * @return array{stock: Collection<int, int>, alerts: Collection<int, int>}
     */
    private function stockFacts(?array $ids = null): array
    {
        if ($ids === []) {
            return ['stock' => collect(), 'alerts' => collect()];
        }

        $stock  = ProductItem::query()->selectRaw('product_id, SUM(quantity) AS stock')->groupBy('product_id');
        $alerts = $this->waitingAlerts();

        if ($ids !== null) {
            $stock->whereIn('product_id', $ids);
            $alerts->whereIn('site_products_items.product_id', $ids);
        }

        return ['stock' => $stock->pluck('stock', 'product_id'), 'alerts' => $alerts->pluck('alerts', 'product_id')];
    }

    /**
     * Valoarea stocului pe produs: bucățile fiecărei variante cu stoc × prețul ei public de vânzare (cu promoțiile active).
     *
     * @return array<int, float>
     */
    private function stockValues(): array
    {
        $values = [];

        // ponytail: prețul se calculează pe variantă (promoții, reduceri pe categorie); pe cataloage foarte mari, exportul durează mai mult
        ProductItem::query()->with('product')->where('quantity', '>', 0)->chunkById(500, function (Collection $items) use (&$values): void {
            foreach ($items as $item) {
                $values[$item->product_id] = ($values[$item->product_id] ?? 0) + $item->quantity * $item->selling_price_guest;
            }
        });

        return $values;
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
