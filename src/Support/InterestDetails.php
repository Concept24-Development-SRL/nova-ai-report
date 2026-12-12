<?php

namespace Concept24\NovaAiReport\Support;

use App\Modules\Kpi\Aggregators\InterestAggregator;
use App\Modules\Kpi\Support\GeoIp;
use App\Modules\Kpi\Support\InternalTraffic;
use Carbon\CarbonImmutable;
use Concept24\NovaAiReport\Http\Support\KpiTables;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Detaliile „Sferei interesului” care cer interogări pe evenimente brute sau pe produse: se încarcă la cerere, pe secțiuni, cu
 * cache propriu (15 minute). `InterestTrends::overview()` rămâne ieftin (doar `kpi_daily_interests`); aici stau lucrurile
 * scumpe: produsele din spatele unui interes, sursele de trafic, drumurile, perechile, harta pe ore, județele etc.
 *
 * Reguli: doar date agregate, anonime (nimic pe persoană; vizitatorii / sesiunile distincte nu se adună din zile sau segmente),
 * parametri din liste albe, rezultate mărginite, SQL doar cu legături. Fără clasele aplicației (agregatorul de interese) secțiunile
 * care le folosesc întorc `available: false`.
 */
final class InterestDetails
{
    /** @var list<string> */
    public const SECTIONS = [
        'node', 'work', 'products', 'searches', 'table', 'revenue', 'sources', 'audience', 'heatmap', 'paths', 'together',
        'carts', 'pricebands', 'region', 'language', 'signals', 'nodefull',
    ];

    /** @var list<string> Județele, cu diacriticele corecte (compararea se face fără diacritice). */
    private const COUNTIES = ['Alba', 'Arad', 'Argeș', 'Bacău', 'Bihor', 'Bistrița-Năsăud', 'Botoșani', 'Brăila', 'Brașov', 'București', 'Buzău', 'Călărași', 'Caraș-Severin', 'Cluj', 'Constanța', 'Covasna', 'Dâmbovița', 'Dolj', 'Galați', 'Giurgiu', 'Gorj', 'Harghita', 'Hunedoara', 'Ialomița', 'Iași', 'Ilfov', 'Maramureș', 'Mehedinți', 'Mureș', 'Neamț', 'Olt', 'Prahova', 'Sălaj', 'Satu Mare', 'Sibiu', 'Suceava', 'Teleorman', 'Timiș', 'Tulcea', 'Vâlcea', 'Vaslui', 'Vrancea'];

    /** Același județ, oricum e scris (cu sau fără diacritice, „Județul X”, Bucharest): cheie de comparare. */
    private static function regionKey(string $region): string
    {
        if (class_exists(GeoIp::class)) {
            $region = GeoIp::normalizeRegion($region);
        }

        return strtr(mb_strtolower(trim($region)), ['ă' => 'a', 'â' => 'a', 'î' => 'i', 'ș' => 's', 'ş' => 's', 'ț' => 't', 'ţ' => 't']);
    }

    /** Numele județului cu diacritice când e unul cunoscut; altfel numele primit, curățat. */
    private static function regionName(string $region): string
    {
        $key = self::regionKey($region);

        foreach (self::COUNTIES as $county) {
            if (self::regionKey($county) === $key) {
                return $county;
            }
        }

        return class_exists(GeoIp::class) ? GeoIp::normalizeRegion($region) : trim($region);
    }

    /**
     * Rânduri `județ => cantitate`, cu județele unificate (nume cu diacritice, duplicatele însumate), cele mai mari întâi.
     *
     * @param  iterable<object>  $rows
     * @return array<string, int>
     */
    private static function mergeRegions(iterable $rows, string $countField): array
    {
        $out = [];

        foreach ($rows as $row) {
            $name       = self::regionName((string) $row->region);
            $out[$name] = ($out[$name] ?? 0) + (int) $row->{$countField};
        }

        arsort($out);

        return $out;
    }

    /** Evenimentele de interes cu produs (vizualizări, coș, dorințe). */
    private const PRODUCT_EVENTS = ['view_item', 'select_item', 'search_result_click', 'add_to_wishlist', 'add_to_cart', 'purchase'];

    private const VIEW_EVENTS = ['view_item', 'select_item', 'search_result_click'];

    /**
     * @return array<string, mixed>
     */
    public static function section(string $section, int $days, string $device, string $visitor, ?string $node = null, ?CarbonImmutable $to = null): array
    {
        [$days, $to] = InterestTrends::window($days, $to);
        $device      = in_array($device, InterestTrends::DEVICES, true) ? $device : 'all';
        $visitor     = in_array($visitor, InterestTrends::VISITORS, true) ? $visitor : 'all';
        $node        = self::cleanNode($node);

        if (! in_array($section, self::SECTIONS, true) || ! KpiTables::interestsAvailable()) {
            return ['available' => false];
        }

        $key = 'nova-ai-report:interest-details:'.md5(implode('|', [$section, $days, $device, $visitor, (string) $node, $to->toDateString(), app()->getLocale(), 'v3']));

        if (($cached = Cache::get($key)) !== null) {
            return $cached;
        }

        return self::locked($key, function () use ($key, $section, $days, $device, $visitor, $node, $to): array {
            if (($cached = Cache::get($key)) !== null) {
                return $cached;
            }

            return self::compute($key, $section, $days, $device, $visitor, $node, $to);
        });
    }

    /**
     * Calculul sub un lacăt pe cheie, ca cererile paralele să nu refacă aceeași interogare scumpă: se așteaptă câteva secunde, apoi
     * se calculează oricum (un lacăt rămas agățat nu blochează secțiunea). Magazinele de cache fără lacăt calculează direct.
     *
     * @param  callable(): array<string, mixed>  $compute
     * @return array<string, mixed>
     */
    public static function locked(string $key, callable $compute): array
    {
        try {
            $lock = Cache::lock($key.':lock', 60);
        } catch (Throwable) {
            return $compute();
        }

        $held = false;

        try {
            $held = $lock->block(5);
        } catch (Throwable) {
            // lacăt indisponibil sau timp expirat: se calculează fără el
        }

        try {
            return $compute();
        } finally {
            if ($held) {
                $lock->release();
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function compute(string $key, string $section, int $days, string $device, string $visitor, ?string $node, CarbonImmutable $to): array
    {
        try {
            $result = ['available' => true] + match ($section) {
                'node'       => self::node($days, $device, $visitor, $node, $to),
                'nodefull'   => self::nodeFull($days, $device, $visitor, $node, $to),
                'work'       => self::work($days, $device, $visitor, $to),
                'products'   => self::products($days, $to),
                'searches'   => self::searches($days, $device, $visitor, $to),
                'table'      => ['rows' => self::tableRows($days, $device, $visitor, $to)] + self::tableMeta($days, $device, $visitor, $to),
                'revenue'    => self::revenue($days, $device, $visitor, $to),
                'sources'    => self::sources($days, $device, $visitor, $to),
                'audience'   => self::audience($days, $device, $visitor, $to),
                'heatmap'    => self::heatmap($days, $device, $visitor, $to, $node),
                'paths'      => self::paths($days, $device, $visitor, $to),
                'together'   => self::together($days, $to),
                'carts'      => self::carts($days, $device, $visitor, $to),
                'pricebands' => self::priceBands($days, $node, $to),
                'region'     => self::region($days, $device, $visitor, $to),
                'language'   => self::language($days, $device, $visitor, $to),
                'signals'    => self::signals($days, $device, $visitor, $to),
            };
        } catch (Throwable $e) {
            report($e);

            return ['available' => false];
        }

        if (($result['available'] ?? true) === false) {
            return $result;
        }

        Cache::put($key, $result, self::ttl($section, $to));

        return $result;
    }

    /** Comenzile anulate nu contează în rapoarte (aceleași statusuri ca în dashboard-ul MCP și la cele mai vândute). */
    private const CANCELLED_STATUS_SLUGS = ['anulata', 'anulat-client'];

    /** Condiție SQL (fără legături de parametri): comanda `$alias` nu are un status de anulare. */
    private static function notCancelledSql(string $alias): string
    {
        return "COALESCE({$alias}.order_status_id, 0) NOT IN (SELECT id FROM site_orders_status WHERE slug IN ('".implode("','", self::CANCELLED_STATUS_SLUGS)."'))";
    }

    /**
     * Secțiunile care depind de stoc se țin 15 minute, la fel o perioadă care include ziua de azi (rollup-ul ei se reface din oră
     * în oră); restul (zile închise, cheia poartă data) până la sfârșitul zilei.
     */
    private const STOCK_SECTIONS = ['work', 'node', 'nodefull', 'products'];

    private static function ttl(string $section, CarbonImmutable $to): \DateTimeInterface
    {
        if (in_array($section, self::STOCK_SECTIONS, true) || $to->gte(CarbonImmutable::today())) {
            return now()->addMinutes((int) config('nova-ai-report.interests.cache_minutes', 15));
        }

        return now('Europe/Bucharest')->endOfDay();
    }

    /**
     * Lista completă a intereselor, pentru exportul CSV: aceleași rânduri ca secțiunea `table`, fără cache.
     *
     * @return list<array<string, mixed>>
     */
    public static function exportRows(int $days, string $device, string $visitor, ?CarbonImmutable $to = null): array
    {
        $device  = in_array($device, InterestTrends::DEVICES, true) ? $device : 'all';
        $visitor = in_array($visitor, InterestTrends::VISITORS, true) ? $visitor : 'all';

        if (! KpiTables::interestsAvailable()) {
            return [];
        }

        return self::section('table', $days, $device, $visitor, null, $to)['rows'] ?? [];
    }

    /** Cheia unui nod: `dimensiune:cheie`, doar dimensiunile cunoscute și caractere sigure. */
    public static function cleanNode(?string $node): ?string
    {
        if ($node === null || ! preg_match('/^(category|brand|attribute_value):(\d{1,12})$/', $node)) {
            return null;
        }

        return $node;
    }

    /**
     * @return array{from: CarbonImmutable, to: CarbonImmutable, prev_from: CarbonImmutable, prev_to: CarbonImmutable}
     */
    private static function period(int $days, CarbonImmutable $to): array
    {
        $from   = $to->subDays($days - 1);
        $prevTo = $from->subDay();

        return ['from' => $from, 'to' => $to, 'prev_from' => $prevTo->subDays($days - 1), 'prev_to' => $prevTo];
    }

    /** `kpi_events` (fără traficul intern) cu sesiunea alăturată și segmentul aplicat, în intervalul zilelor. */
    private static function events(CarbonImmutable $from, CarbonImmutable $to, string $device, string $visitor): Builder
    {
        return InterestTrends::segment(
            InternalTraffic::events('e')->leftJoin('kpi_sessions as s', 's.session_id', '=', 'e.session_id'),
            $device,
            $visitor,
        )->whereBetween('e.created_at', InterestTrends::range($from, $to));
    }

    /**
     * Faptele unei dimensiuni (câte un rând per eveniment atribuit), cu segmentul aplicat; null când agregatorul aplicației lipsește.
     */
    private static function facts(string $dimension, CarbonImmutable $from, CarbonImmutable $to, string $device, string $visitor): ?Builder
    {
        if (! class_exists(InterestAggregator::class)) {
            return null;
        }

        [$start, $end] = InterestTrends::range($from, $to);
        $query         = DB::query()->fromSub(InterestAggregator::facts($dimension, $start, $end, [], InterestAggregator::commonAttributeValues()), 'f');

        if ($device !== 'all') {
            $query->where('f.device', $device);
        }

        if ($visitor !== 'all') {
            $query->where('f.visitor', $visitor);
        }

        return $query;
    }

    /**
     * Titlul (limba aplicației, apoi orice limbă), prețul, stocul și linkul din CMS ale produselor.
     *
     * @param  list<int|string>  $ids
     * @return array<int, array{title: string, url: string, stock: float, price: float|null, category_id: int|null, brand_id: int|null}>
     */
    private static function productInfo(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));

        if ($ids === []) {
            return [];
        }

        $locale   = app()->getLocale();
        $fallback = (string) config('app.fallback_locale');
        $trans    = DB::table('site_products_trans')->whereIn('product_id', $ids)->get(['product_id', 'locale', 'title'])->groupBy('product_id');
        $items    = DB::table('site_products_items')->whereIn('product_id', $ids)->where('is_active', 1)->whereNull('deleted_at')
            ->groupBy('product_id')->selectRaw('product_id, SUM(quantity) AS stock, MIN(NULLIF(price, 0)) AS price')->get()->keyBy('product_id');
        $products = DB::table('site_products')->whereIn('id', $ids)->get(['id', 'category_id', 'brand_id', 'original_title'])->keyBy('id');
        $out      = [];

        foreach ($ids as $id) {
            $rows  = $trans->get($id, collect());
            $row   = $rows->firstWhere('locale', $locale) ?? $rows->firstWhere('locale', $fallback) ?? $rows->first(fn ($r): bool => (string) $r->title !== '');
            $title = $row !== null && (string) $row->title !== '' ? (string) $row->title : (string) ($products[$id]->original_title ?? ('#'.$id));
            $item  = $items->get($id);

            $out[$id] = [
                'title'       => $title,
                'url'         => InterestTrends::novaUrl('product', 'products', $id),
                'stock'       => (float) ($item->stock ?? 0),
                'price'       => $item !== null && $item->price !== null ? (float) $item->price : null,
                'category_id' => isset($products[$id]) ? (int) $products[$id]->category_id : null,
                'brand_id'    => isset($products[$id]) ? (int) $products[$id]->brand_id : null,
            ];
        }

        return $out;
    }

    /**
     * Interesul ales: pâlnia lui (vizualizări → coșuri → dorințe → comenzi) și primele 5 produse care îl alimentează.
     *
     * @return array<string, mixed>
     */
    private static function node(int $days, string $device, string $visitor, ?string $node, CarbonImmutable $to): array
    {
        if ($node === null) {
            return ['node' => null, 'funnel' => [], 'products' => []];
        }

        [$dimension, $key] = explode(':', $node, 2);
        $period            = self::period($days, $to);

        $sum = DB::table('kpi_daily_interests')
            ->whereBetween('date', [$period['from']->toDateString(), $period['to']->toDateString()])
            ->where('dimension', $dimension)->where('dim_key', $key)->where('device', $device)->where('visitor_type', $visitor)
            ->selectRaw('COALESCE(SUM(views),0) AS views, COALESCE(SUM(carts),0) AS carts, COALESCE(SUM(wishlist),0) AS wishlist, COALESCE(SUM(purchases),0) AS purchases')
            ->first();

        $steps  = ['views' => (int) $sum->views, 'carts' => (int) $sum->carts, 'purchases' => (int) $sum->purchases];
        $funnel = [];
        $before = null;

        foreach ($steps as $name => $value) {
            $funnel[] = ['step' => $name, 'value' => $value, 'rate' => $before !== null && $before > 0 && $value <= $before ? round($value / $before, 4) : null];
            $before   = $value;
        }

        $products = [];
        $facts    = self::facts($dimension, $period['from'], $period['to'], $device, $visitor);

        if ($facts !== null) {
            $views = "'".implode("','", self::VIEW_EVENTS)."'";
            $rows  = $facts->where('f.dim_key', $key)->whereNotNull('f.product_id')
                ->groupBy('f.product_id')
                ->selectRaw("f.product_id, SUM(f.event_name IN ({$views})) AS views, SUM(f.event_name = 'add_to_cart') AS carts,
                    COUNT(DISTINCT CASE WHEN f.event_name = 'purchase' THEN f.order_id END) AS orders, SUM(f.weight) AS score")
                ->orderByRaw('score DESC')->limit(5)->get();
            $info = self::productInfo($rows->pluck('product_id')->all());

            foreach ($rows as $row) {
                $p          = $info[(int) $row->product_id] ?? null;
                $products[] = [
                    'id'     => (int) $row->product_id, 'title' => $p['title'] ?? ('#'.$row->product_id), 'views' => (int) $row->views, 'carts' => (int) $row->carts,
                    'orders' => (int) $row->orders, 'stock' => $p['stock']     ?? null, 'price' => $p['price'] ?? null, 'url' => $p['url'] ?? null,
                ];
            }
        }

        return ['node' => $node, 'funnel' => $funnel, 'wishlist' => (int) $sum->wishlist, 'products' => $products];
    }

    /**
     * Totul despre un interes, pentru Atlas: pâlnia și produsele, sursele de trafic, județele (când localizarea e activă) și,
     * la categorii, drumurile spre alte categorii.
     *
     * @return array<string, mixed>
     */
    private static function nodeFull(int $days, string $device, string $visitor, ?string $node, CarbonImmutable $to): array
    {
        $base = self::node($days, $device, $visitor, $node, $to);

        if ($node === null) {
            return $base + ['sources' => [], 'regions' => [], 'paths' => []];
        }

        [$dimension, $key] = explode(':', $node, 2);
        $period            = self::period($days, $to);
        $facts             = self::facts($dimension, $period['from'], $period['to'], $device, $visitor);
        $sources           = [];
        $regions           = [];

        if ($facts !== null) {
            $joined = fn (): Builder => (clone $facts)->leftJoin('kpi_sessions as ks', 'ks.session_id', '=', 'f.session_id')->where('f.dim_key', $key)->whereNotNull('f.session_id');
            $source = "COALESCE(NULLIF(ks.source, ''), 'necunoscut')";
            $total  = max(1, (int) $joined()->selectRaw('COUNT(DISTINCT f.session_id) AS n')->value('n'));

            foreach ($joined()->groupByRaw($source)->selectRaw("{$source} AS src, COUNT(DISTINCT f.session_id) AS sessions")->orderByDesc('sessions')->limit(6)->get() as $row) {
                $sources[] = ['source' => (string) $row->src, 'sessions' => (int) $row->sessions, 'share' => round((int) $row->sessions / $total, 4)];
            }

            if (Schema::hasColumn('kpi_sessions', 'region')) {
                foreach ($joined()->whereNotNull('ks.region')->where('ks.region', '<>', '')->groupBy('ks.region')
                    ->selectRaw('ks.region AS region, COUNT(DISTINCT f.session_id) AS sessions')->orderByDesc('sessions')->limit(6)->get() as $row) {
                    $regions[] = ['region' => (string) $row->region, 'sessions' => (int) $row->sessions, 'share' => round((int) $row->sessions / $total, 4)];
                }
            }
        }

        $paths = [];

        if ($dimension === 'category') {
            foreach (self::section('paths', $days, $device, $visitor, null, $to)['items'] ?? [] as $item) {
                if ($item['id'] === $node) {
                    $paths = $item['next'];
                }
            }
        }

        return $base + ['sources' => $sources, 'regions' => $regions, 'paths' => $paths];
    }

    /**
     * „Interes fără stoc”: interesele afișate, cu produsele active, cele fără stoc, zilele de stoc la ritmul vânzărilor (ascunse
     * sub 5 vânzări în 30 de zile), ponderea vizualizărilor pe produse fără stoc și cererile „anunță-mă”.
     *
     * @return array<string, mixed>
     */
    private static function work(int $days, string $device, string $visitor, CarbonImmutable $to): array
    {
        $nodes = InterestTrends::overview($days, $device, $visitor, false, $to)['nodes'];

        if ($nodes === []) {
            return ['items' => []];
        }

        $period = self::period($days, $to);
        $stock  = DB::table('site_products as p')
            ->leftJoin('site_products_items as i', fn ($join) => $join->on('i.product_id', '=', 'p.id')->where('i.is_active', 1)->whereNull('i.deleted_at'))
            ->where('p.is_active', 1)->whereNull('p.deleted_at')
            ->groupBy('p.id', 'p.category_id', 'p.brand_id')
            ->selectRaw('p.id, p.category_id, p.brand_id, COALESCE(SUM(i.quantity), 0) AS stock')->get();

        $stockOf    = $stock->pluck('stock', 'id')->map(fn ($v): float => (float) $v)->all();
        $activity   = DB::table('kpi_daily_products')
            ->whereBetween('date', [$period['from']->toDateString(), $period['to']->toDateString()])
            ->groupBy('product_id')->selectRaw('product_id, SUM(views) AS views, SUM(stock_alerts) AS alerts')->get()->keyBy('product_id');
        $sold       = DB::table('kpi_daily_products')
            ->whereBetween('date', [$to->subDays(29)->toDateString(), $to->toDateString()])
            ->groupBy('product_id')->selectRaw('product_id, SUM(units_sold) AS sold')->pluck('sold', 'product_id');
        $attributes = DB::table('site_products_attributes')->whereIn('attribute_value_id', array_column(array_filter($nodes, fn (array $n): bool => $n['dimension'] === 'attribute_value'), 'key'))
            ->get(['product_id', 'attribute_value_id'])->groupBy('attribute_value_id');

        $items = [];

        foreach ($nodes as $node) {
            $ids = match ($node['dimension']) {
                'category'        => $stock->where('category_id', (int) $node['key'])->pluck('id')->all(),
                'brand'           => $stock->where('brand_id', (int) $node['key'])->pluck('id')->all(),
                default           => collect($attributes->get((int) $node['key'], collect()))->pluck('product_id')->unique()->filter(fn ($id): bool => isset($stockOf[$id]))->values()->all(),
            };

            if ($ids === []) {
                continue;
            }

            $zero     = array_values(array_filter($ids, fn ($id): bool => $stockOf[$id] <= 0));
            $views    = (int) array_sum(array_map(fn ($id): int => (int) ($activity[$id]->views ?? 0), $ids));
            $viewsOut = (int) array_sum(array_map(fn ($id): int => (int) ($activity[$id]->views ?? 0), $zero));
            $alerts   = (int) array_sum(array_map(fn ($id): int => (int) ($activity[$id]->alerts ?? 0), $ids));
            $units    = (float) array_sum(array_map(fn ($id): float => (float) ($sold[$id] ?? 0), $ids));
            $total    = (float) array_sum(array_map(fn ($id): float => max(0.0, $stockOf[$id]), $ids));

            $items[] = [
                'id'              => $node['id'], 'label' => $node['label'], 'group' => $node['group'] ?? null, 'dimension' => $node['dimension'], 'interest' => $node['interest'], 'trend' => $node['trend'],
                'products'        => count($ids), 'zero_stock' => count($zero),
                'sold_30d'        => (int) $units,
                'days_of_stock'   => $units >= 5 ? (int) round($total / ($units / 30)) : null,
                'views_out_share' => $views > 0 ? round($viewsOut / $views, 4) : null,
                'stock_alerts'    => $alerts,
            ];
        }

        usort($items, fn (array $a, array $b): int => ($b['interest'] * (1 + $b['zero_stock'] / max(1, $b['products']))) <=> ($a['interest'] * (1 + $a['zero_stock'] / max(1, $a['products']))));

        return ['items' => $items, 'min_sales' => 5];
    }

    /**
     * Produsele dorite și necumpărate (coș, dorințe, alerte, fără comandă) și performanța în liste (afișări, clicuri, poziție), pe perioadă.
     *
     * @return array<string, mixed>
     */
    private static function products(int $days, CarbonImmutable $to): array
    {
        $period      = self::period($days, $to);
        $minViews    = max(1, (int) config('nova-ai-report.interests.min_product_views', 20));
        $minImpress  = max(1, (int) config('nova-ai-report.interests.min_list_impressions', 50));
        $rows        = DB::table('kpi_daily_products')
            ->whereBetween('date', [$period['from']->toDateString(), $period['to']->toDateString()])
            ->groupBy('product_id')
            ->selectRaw('product_id, SUM(views) AS views, SUM(add_to_carts) AS carts, SUM(add_to_wishlist) AS wishlist, SUM(purchases) AS purchases,
                SUM(units_sold) AS units, SUM(cart_removals) AS removals, SUM(price_alerts) AS price_alerts, SUM(stock_alerts) AS stock_alerts,
                SUM(list_impressions) AS impressions, SUM(list_clicks) AS clicks,
                SUM(avg_list_position * list_impressions) / NULLIF(SUM(CASE WHEN avg_list_position IS NOT NULL THEN list_impressions END), 0) AS position')
            ->get();

        $wanted = $rows->filter(fn ($r): bool => (int) $r->views >= $minViews && (int) $r->purchases === 0
                                                                              && ((int) $r->carts + (int) $r->wishlist + (int) $r->price_alerts + (int) $r->stock_alerts) > 0)
            ->sortByDesc(fn ($r): int => (int) $r->carts + (int) $r->wishlist + (int) $r->price_alerts + (int) $r->stock_alerts)->take(15)->values();

        $listing = $rows->filter(fn ($r): bool => (int) $r->impressions >= $minImpress)
            ->sortByDesc(fn ($r): int => (int) $r->impressions)->take(15)->values();

        $info  = self::productInfo($wanted->pluck('product_id')->merge($listing->pluck('product_id'))->all());
        $shape = fn ($r): array => [
            'id'          => (int) $r->product_id, 'title' => $info[(int) $r->product_id]['title'] ?? ('#'.$r->product_id), 'url' => $info[(int) $r->product_id]['url'] ?? null,
            'price'       => $info[(int) $r->product_id]['price']                                  ?? null, 'stock' => $info[(int) $r->product_id]['stock'] ?? null,
            'views'       => (int) $r->views, 'carts' => (int) $r->carts, 'wishlist' => (int) $r->wishlist, 'purchases' => (int) $r->purchases,
            'removals'    => (int) $r->removals, 'price_alerts' => (int) $r->price_alerts, 'stock_alerts' => (int) $r->stock_alerts,
            'impressions' => (int) $r->impressions, 'clicks' => (int) $r->clicks,
            'ctr'         => (int) $r->impressions > 0 ? round((int) $r->clicks / (int) $r->impressions, 4) : null,
            'position'    => $r->position !== null ? round((float) $r->position, 1) : null,
        ];

        $totalImpr = (int) $rows->sum('impressions');

        return [
            'wanted'      => $wanted->map($shape)->all(), 'listing' => $listing->map($shape)->all(),
            'min_views'   => $minViews, 'min_impressions' => $minImpress,
            'average_ctr' => $totalImpr > 0 ? round((int) $rows->sum('clicks') / $totalImpr, 4) : null,
        ];
    }

    /**
     * Ce caută lumea: termenii de top cu tendință, termenii noi, cei fără rezultat și ponderea căutărilor fără rezultat.
     *
     * @return array<string, mixed>
     */
    private static function searches(int $days, string $device, string $visitor, CarbonImmutable $to): array
    {
        $period = self::period($days, $to);

        $sum = function (CarbonImmutable $from, CarbonImmutable $end) use ($device, $visitor) {
            return DB::table('kpi_daily_interests')
                ->where('dimension', 'search')->where('device', $device)->where('visitor_type', $visitor)
                ->whereBetween('date', [$from->toDateString(), $end->toDateString()])
                ->groupBy('dim_key')->selectRaw('dim_key, MAX(label) AS label, SUM(searches) AS searches, SUM(no_results) AS no_results')->get()->keyBy('dim_key');
        };

        $current  = $sum($period['from'], $period['to']);
        $previous = $sum($period['prev_from'], $period['prev_to']);
        $min      = max(1, (int) config('nova-ai-report.interests.min_term_searches', 3));
        $shape    = function ($row, string $field) use ($previous): array {
            $before = (int) ($previous[$row->dim_key]->{$field} ?? 0);

            return [
                'term'   => (string) $row->label, 'searches' => (int) $row->searches, 'no_results' => (int) $row->no_results,
                'trend'  => $before > 0 ? round(((int) $row->{$field} - $before) / $before * 100, 1) : null,
                'is_new' => ! isset($previous[$row->dim_key]),
            ];
        };

        $top  = $current->filter(fn ($r): bool => (int) $r->searches > 0)->sortByDesc(fn ($r): int => (int) $r->searches)->take(10)->values();
        $new  = $previous->isEmpty() ? collect() : $current->filter(fn ($r): bool => (int) $r->searches >= $min && ! isset($previous[$r->dim_key]))->sortByDesc(fn ($r): int => (int) $r->searches)->take(8)->values();
        $none = $current->filter(fn ($r): bool => (int) $r->no_results > 0)->sortByDesc(fn ($r): int => (int) $r->no_results)->take(10)->values();

        $total   = (int) $current->sum('searches');
        $noRes   = (int) $current->sum('no_results');
        $pTotal  = (int) $previous->sum('searches');
        $pNoRes  = (int) $previous->sum('no_results');

        return [
            'top'                      => $top->map(fn ($r): array => $shape($r, 'searches'))->all(),
            'new'                      => $new->map(fn ($r): array => $shape($r, 'searches'))->all(),
            'no_results'               => $none->map(fn ($r): array => $shape($r, 'no_results'))->all(),
            'searches'                 => $total, 'no_result_searches' => $noRes,
            'no_result_share'          => $total  > 0 ? round($noRes / $total, 4) : null,
            'previous_no_result_share' => $pTotal > 0 ? round($pNoRes / $pTotal, 4) : null,
            'min_term_searches'        => $min,
        ];
    }

    /**
     * Toate interesele peste prag (categorii, branduri, valori de atribut), cu sesiunile și vizitatorii distincți ai perioadei.
     *
     * @return list<array<string, mixed>>
     */
    private static function tableRows(int $days, string $device, string $visitor, CarbonImmutable $to): array
    {
        $period   = self::period($days, $to);
        $minTable = max(1, (int) config('nova-ai-report.interests.table_min_sessions', 3));
        $cap      = 300;
        $out      = [];

        foreach (array_keys(InterestTrends::LIMITS) as $dimension) {
            $now  = self::dimensionTotals($dimension, $period['from'], $period['to'], $device, $visitor);
            $prev = self::dimensionTotals($dimension, $period['prev_from'], $period['prev_to'], $device, $visitor);

            if ($now === []) {
                continue;
            }

            uasort($now, fn (array $a, array $b): int => $b['score'] <=> $a['score']);

            $total     = array_sum(array_column($now, 'score'));
            $prevTotal = array_sum(array_column($prev, 'score'));
            $top       = array_slice($now, 0, $cap, true);
            $labels    = [];

            foreach (array_chunk(array_keys($top), 400) as $chunk) {
                $labels += InterestTrends::labels($dimension, $chunk);
            }

            $facts   = self::facts($dimension, $period['from'], $period['to'], $device, $visitor);
            $counts  = $facts === null ? collect() : $facts->whereIn('f.dim_key', array_keys($top))->groupBy('f.dim_key')
                ->selectRaw("f.dim_key, COUNT(DISTINCT f.visitor_id) AS visitors, COUNT(DISTINCT f.session_id) AS sessions,
                    COUNT(DISTINCT CASE WHEN f.event_name = 'purchase' THEN f.order_id END) AS purchases")->get()->keyBy('dim_key');
            $maxShare = 0.0;

            foreach ($top as $row) {
                $maxShare = max($maxShare, $total > 0 ? $row['score'] / $total : 0.0);
            }

            foreach ($top as $key => $row) {
                $count = $counts->get((string) $key);
                $sess  = $count !== null ? (int) $count->sessions : $row['sessions'];

                if (! isset($labels[$key]) || $row['score'] <= 0 || $sess < $minTable) {
                    continue;
                }

                $share     = $total     > 0 ? $row['score']                              / $total : 0.0;
                $prevShare = $prevTotal > 0 && isset($prev[$key]) ? $prev[$key]['score'] / $prevTotal : 0.0;
                $orders    = $count !== null ? (int) $count->purchases : $row['purchases'];

                $out[] = [
                    'id'         => $dimension.':'.$key, 'label' => $labels[$key]['label'], 'dimension' => $dimension, 'group' => $labels[$key]['group'] ?? null,
                    'interest'   => $maxShare > 0 ? (int) round($share / $maxShare * 100) : 0,
                    'trend'      => $prevShare >= InterestTrends::MIN_BASELINE_SHARE ? round(($share - $prevShare) / $prevShare * 100, 1) : null,
                    'is_new'     => $prevShare < InterestTrends::MIN_BASELINE_SHARE,
                    'sessions'   => $sess, 'visitors' => $count !== null ? (int) $count->visitors : null,
                    'views'      => $row['views'], 'carts' => $row['carts'], 'wishlist' => $row['wishlist'], 'purchases' => $orders,
                    'conversion' => $sess > 0 ? round($orders / $sess, 4) : 0.0, 'url' => $labels[$key]['url'],
                ];
            }
        }

        return $out;
    }

    /**
     * @return array<string, mixed>
     */
    private static function tableMeta(int $days, string $device, string $visitor, CarbonImmutable $to): array
    {
        return ['min_sessions' => max(1, (int) config('nova-ai-report.interests.table_min_sessions', 3))];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private static function dimensionTotals(string $dimension, CarbonImmutable $from, CarbonImmutable $to, string $device, string $visitor): array
    {
        $out = [];

        foreach (DB::table('kpi_daily_interests')
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->where('dimension', $dimension)->where('device', $device)->where('visitor_type', $visitor)
            ->groupBy('dim_key')
            ->selectRaw('dim_key, SUM(score) AS score, SUM(sessions) AS sessions, SUM(views) AS views, SUM(carts) AS carts, SUM(wishlist) AS wishlist, SUM(purchases) AS purchases')
            ->get() as $row) {
            $out[(string) $row->dim_key] = [
                'score'    => (float) $row->score, 'sessions' => (int) $row->sessions, 'views' => (int) $row->views, 'carts' => (int) $row->carts,
                'wishlist' => (int) $row->wishlist, 'purchases' => (int) $row->purchases,
            ];
        }

        return $out;
    }

    /**
     * Cota de interes față de cota de venituri, pe categorii și branduri (venit din `kpi_daily_products`, după categoria principală / brand).
     *
     * @return array<string, mixed>
     */
    private static function revenue(int $days, string $device, string $visitor, CarbonImmutable $to): array
    {
        $period = self::period($days, $to);
        $result = [];

        foreach (['category' => 'category_id', 'brand' => 'brand_id'] as $dimension => $column) {
            $interest = self::dimensionTotals($dimension, $period['from'], $period['to'], $device, $visitor);
            $revenue  = DB::table('kpi_daily_products as d')->join('site_products as p', 'p.id', '=', 'd.product_id')
                ->whereBetween('d.date', [$period['from']->toDateString(), $period['to']->toDateString()])
                ->whereNotNull("p.{$column}")->where("p.{$column}", '>', 0)
                ->groupBy("p.{$column}")->selectRaw("p.{$column} AS k, SUM(d.revenue) AS revenue")->pluck('revenue', 'k')
                ->map(fn ($v): float => (float) $v)->all();

            $score      = array_sum(array_column($interest, 'score'));
            $totalRev   = array_sum($revenue);
            $candidates = array_unique(array_merge(
                array_slice(array_keys($interest), 0, 0),
                array_keys(array_slice(self::sortedBy($interest, 'score'), 0, 12, true)),
                array_keys(array_slice($revenue, 0, 0, true)),
            ));
            arsort($revenue);
            $candidates = array_unique(array_merge($candidates, array_map('strval', array_keys(array_slice($revenue, 0, 12, true)))));
            $labels     = InterestTrends::labels($dimension, $candidates);
            $items      = [];

            foreach ($candidates as $key) {
                $key = (string) $key;

                if (! isset($labels[$key])) {
                    continue;
                }

                $iShare = $score    > 0 && isset($interest[$key]) ? $interest[$key]['score'] / $score : 0.0;
                $rShare = $totalRev > 0 ? ($revenue[$key] ?? 0.0)                            / $totalRev : 0.0;

                if ($iShare <= 0 && $rShare <= 0) {
                    continue;
                }

                $items[] = ['id' => $dimension.':'.$key, 'label' => $labels[$key]['label'], 'interest_share' => round($iShare, 4), 'revenue_share' => round($rShare, 4), 'revenue' => round($revenue[$key] ?? 0.0, 2)];
            }

            usort($items, fn (array $a, array $b): int => max($b['interest_share'], $b['revenue_share']) <=> max($a['interest_share'], $a['revenue_share']));
            $result[$dimension] = array_slice($items, 0, 12);
        }

        return $result;
    }

    /**
     * @param  array<string, array<string, mixed>>  $rows
     * @return array<string, array<string, mixed>>
     */
    private static function sortedBy(array $rows, string $field): array
    {
        uasort($rows, fn (array $a, array $b): int => $b[$field] <=> $a[$field]);

        return $rows;
    }

    /**
     * Interesul pe sursa traficului (sursă / mediu) și pe campanie: ce interese aduce fiecare și, cu costurile importate, costul pe sesiune
     * interesată. Sesiunile fără sursă (sau fără rând în `kpi_sessions`) intră la „necunoscut”, cu ponderea lor.
     *
     * @return array<string, mixed>
     */
    private static function sources(int $days, string $device, string $visitor, CarbonImmutable $to): array
    {
        $period = self::period($days, $to);
        $facts  = self::facts('category', $period['from'], $period['to'], $device, $visitor);

        if ($facts === null) {
            return ['available' => false];
        }

        $source = "COALESCE(NULLIF(ks.source, ''), 'necunoscut')";
        $medium = "COALESCE(NULLIF(ks.medium, ''), '')";
        $base   = fn (): Builder => (clone $facts)->leftJoin('kpi_sessions as ks', 'ks.session_id', '=', 'f.session_id')->whereNotNull('f.session_id');

        $totals = $base()->groupByRaw("{$source}, {$medium}, ks.campaign")
            ->selectRaw("{$source} AS src, {$medium} AS med, ks.campaign AS campaign, COUNT(DISTINCT f.session_id) AS sessions")->get();
        $all    = (int) $base()->selectRaw('COUNT(DISTINCT f.session_id) AS n')->value('n');

        $keys   = array_column(array_filter(InterestTrends::overview($days, $device, $visitor, false, $to)['nodes'], fn (array $n): bool => $n['dimension'] === 'category'), 'key');
        $byNode = $keys === [] ? collect() : $base()->whereIn('f.dim_key', $keys)->groupByRaw("{$source}, {$medium}, ks.campaign, f.dim_key")
            ->selectRaw("{$source} AS src, {$medium} AS med, ks.campaign AS campaign, f.dim_key AS k, COUNT(DISTINCT f.session_id) AS sessions")->get();
        $labels = InterestTrends::labels('category', $keys);

        $top = function ($rows) use ($labels): array {
            return $rows->sortByDesc(fn ($r): int => (int) $r->sessions)->take(3)
                ->map(fn ($r): array => ['label' => $labels[(string) $r->k]['label'] ?? (string) $r->k, 'sessions' => (int) $r->sessions])->values()->all();
        };

        $sourceRows = [];
        $unknown    = 0;

        foreach ($totals->groupBy(fn ($r): string => $r->src.'|'.$r->med) as $group => $rows) {
            [$src, $med] = explode('|', $group, 2);
            $sessions    = (int) $rows->sum('sessions');

            if ($src === 'necunoscut') {
                $unknown += $sessions;
            }

            $sourceRows[] = [
                'source'    => $src, 'medium' => $med, 'sessions' => $sessions, 'share' => $all > 0 ? round($sessions / $all, 4) : 0.0,
                'interests' => $top($byNode->filter(fn ($r): bool => $r->src === $src && $r->med === $med)->groupBy('k')->map(fn ($g) => (object) ['k' => $g->first()->k, 'sessions' => $g->sum('sessions')])),
            ];
        }

        usort($sourceRows, fn (array $a, array $b): int => $b['sessions'] <=> $a['sessions']);

        $costs = Schema::hasTable('kpi_campaign_costs')
            ? DB::table('kpi_campaign_costs')->whereBetween('date', [$period['from']->toDateString(), $period['to']->toDateString()])
                ->groupBy('campaign')->selectRaw('campaign, SUM(cost) AS cost, MAX(currency) AS currency')->get()->keyBy('campaign')
            : collect();

        $campaigns = [];

        foreach ($totals->filter(fn ($r): bool => (string) $r->campaign !== '')->groupBy('campaign') as $campaign => $rows) {
            $sessions    = (int) $rows->sum('sessions');
            $cost        = $costs->get($campaign);
            $campaigns[] = [
                'campaign'         => (string) $campaign, 'source' => (string) $rows->first()->src, 'medium' => (string) $rows->first()->med, 'sessions' => $sessions,
                'cost'             => $cost !== null ? round((float) $cost->cost, 2) : null, 'currency' => $cost->currency ?? null,
                'cost_per_session' => $cost !== null && $sessions > 0 && (float) $cost->cost > 0 ? round((float) $cost->cost / $sessions, 2) : null,
                'interests'        => $top($byNode->filter(fn ($r): bool => (string) $r->campaign === (string) $campaign)->groupBy('k')->map(fn ($g) => (object) ['k' => $g->first()->k, 'sessions' => $g->sum('sessions')])),
            ];
        }

        usort($campaigns, fn (array $a, array $b): int => $b['sessions'] <=> $a['sessions']);

        return [
            'sources'             => array_slice($sourceRows, 0, 10), 'campaigns' => array_slice($campaigns, 0, 8),
            'interested_sessions' => $all, 'unknown_share' => $all > 0 ? round($unknown / $all, 4) : null,
            'has_costs'           => $costs->isNotEmpty(),
        ];
    }

    /**
     * Pe interes: vizitatori noi / reveniți și mobil / desktop, ca cote din sesiunile cu segment cunoscut (din rollup).
     *
     * @return array<string, mixed>
     */
    private static function audience(int $days, string $device, string $visitor, CarbonImmutable $to): array
    {
        $period = self::period($days, $to);
        $nodes  = array_slice(array_values(array_filter(InterestTrends::overview($days, 'all', 'all', false, $to)['nodes'], fn (array $n): bool => $n['dimension'] === 'category')), 0, 10);

        if ($nodes === []) {
            return ['items' => []];
        }

        $keys = array_column($nodes, 'key');
        $rows = DB::table('kpi_daily_interests')
            ->whereBetween('date', [$period['from']->toDateString(), $period['to']->toDateString()])
            ->where('dimension', 'category')->whereIn('dim_key', $keys)
            ->where(fn ($q) => $q->where(fn ($i) => $i->where('device', 'all')->whereIn('visitor_type', ['new', 'returning']))
                ->orWhere(fn ($i) => $i->where('visitor_type', 'all')->whereIn('device', ['desktop', 'mobile', 'tablet'])))
            ->groupBy('dim_key', 'device', 'visitor_type')->selectRaw('dim_key, device, visitor_type, SUM(sessions) AS sessions')->get();

        $by = [];

        foreach ($rows as $row) {
            $by[$row->dim_key][$row->visitor_type !== 'all' ? $row->visitor_type : $row->device] = (int) $row->sessions;
        }

        $share = function (array $parts, array $names): array {
            $total = array_sum(array_map(fn (string $n): int => $parts[$n] ?? 0, $names));

            return array_map(fn (string $n): ?float => $total > 0 ? round(($parts[$n] ?? 0) / $total, 4) : null, array_combine($names, $names));
        };

        $items = array_map(fn (array $n): array => [
            'id'      => $n['id'], 'label' => $n['label'],
            'visitor' => $share($by[$n['key']] ?? [], ['new', 'returning']),
            'device'  => $share($by[$n['key']] ?? [], ['desktop', 'mobile', 'tablet']),
        ], $nodes);

        $overall = ['visitor' => ['new' => 0, 'returning' => 0], 'device' => ['desktop' => 0, 'mobile' => 0, 'tablet' => 0]];

        foreach ($by as $parts) {
            foreach (['new', 'returning'] as $n) {
                $overall['visitor'][$n] += $parts[$n] ?? 0;
            }

            foreach (['desktop', 'mobile', 'tablet'] as $n) {
                $overall['device'][$n] += $parts[$n] ?? 0;
            }
        }

        return ['items' => $items, 'overall' => ['visitor' => $share($overall['visitor'], ['new', 'returning']), 'device' => $share($overall['device'], ['desktop', 'mobile', 'tablet'])]];
    }

    /**
     * Ziua săptămânii × ora: sesiunile cu interes (vizualizări, coș, dorințe, căutări) și comenzile; doar pentru perioade de cel puțin 30 de zile.
     *
     * @return array<string, mixed>
     */
    private static function heatmap(int $days, string $device, string $visitor, CarbonImmutable $to, ?string $node = null): array
    {
        if ($days < 30) {
            return ['too_short' => true, 'cells' => []];
        }

        $period = self::period($days, $to);
        $events = ['view_item', 'select_item', 'add_to_cart', 'add_to_wishlist', 'category_view', 'view_item_list', 'search_performed', 'purchase'];
        $rows   = self::events($period['from'], $period['to'], $device, $visitor)->whereIn('e.event_name', $events)
            ->groupByRaw('WEEKDAY(e.created_at), HOUR(e.created_at)')
            ->selectRaw("WEEKDAY(e.created_at) AS d, HOUR(e.created_at) AS h, COUNT(DISTINCT e.session_id) AS sessions,
                COUNT(DISTINCT CASE WHEN e.event_name = 'purchase' AND e.source = 'backend' THEN e.order_id END) AS orders")->get();

        $cells = [];

        foreach ($rows as $row) {
            $cells[] = ['d' => (int) $row->d, 'h' => (int) $row->h, 'sessions' => (int) $row->sessions, 'orders' => (int) $row->orders];
        }

        return ['too_short' => false, 'cells' => $cells, 'node_cells' => $node === null ? null : self::heatmapNode($period, $device, $visitor, $events, $node)];
    }

    /**
     * Sesiunile unui interes pe zi și oră (aceleași evenimente ca harta generală, doar cele legate de interes).
     *
     * @param  array{from: CarbonImmutable, to: CarbonImmutable}  $period
     * @param  list<string>  $events
     * @return list<array{d: int, h: int, sessions: int}>
     */
    private static function heatmapNode(array $period, string $device, string $visitor, array $events, string $node): array
    {
        [$dimension, $key] = explode(':', $node, 2);
        $query             = self::events($period['from'], $period['to'], $device, $visitor)->whereIn('e.event_name', $events);

        match ($dimension) {
            'category'        => $query->leftJoin('site_products as p', 'p.id', '=', 'e.product_id')->where(fn ($w) => $w->where('p.category_id', (int) $key)->orWhere('e.category_id', (int) $key)),
            'brand'           => $query->join('site_products as p', 'p.id', '=', 'e.product_id')->where('p.brand_id', (int) $key),
            default           => $query->join('site_products_attributes as pa', 'pa.product_id', '=', 'e.product_id')->where('pa.attribute_value_id', (int) $key),
        };

        return $query->groupByRaw('WEEKDAY(e.created_at), HOUR(e.created_at)')
            ->selectRaw('WEEKDAY(e.created_at) AS d, HOUR(e.created_at) AS h, COUNT(DISTINCT e.session_id) AS sessions')->get()
            ->map(fn ($r): array => ['d' => (int) $r->d, 'h' => (int) $r->h, 'sessions' => (int) $r->sessions])->all();
    }

    /**
     * Drumuri între categorii: din sesiunile cu categoria A, cota care trece apoi la B (în ordinea primei vizite), cel puțin
     * `paths_min_sessions` sesiuni pe pereche; plus „după ce cumpără din A, cumpără din B” (comenzi succesive, ultimele 12 luni, doar totaluri).
     *
     * @return array<string, mixed>
     */
    private static function paths(int $days, string $device, string $visitor, CarbonImmutable $to): array
    {
        $period = self::period($days, $to);
        $min    = max(2, (int) config('nova-ai-report.interests.paths_min_sessions', 20));

        $products = self::events($period['from'], $period['to'], $device, $visitor)
            ->join('site_products as p', 'p.id', '=', 'e.product_id')
            ->whereIn('e.event_name', ['view_item', 'select_item'])->whereNotNull('p.category_id')->whereNotNull('e.session_id')
            ->selectRaw('e.session_id, p.category_id AS cat, e.created_at');
        $pages = self::events($period['from'], $period['to'], $device, $visitor)
            ->whereIn('e.event_name', ['category_view', 'view_item_list'])->whereNotNull('e.category_id')->whereNotNull('e.session_id')
            ->selectRaw('e.session_id, e.category_id AS cat, e.created_at');
        $union = $products->unionAll($pages);

        $with = 'WITH ev AS ('.$union->toSql().'), first_seen AS (SELECT session_id, cat, MIN(created_at) AS first_at FROM ev GROUP BY session_id, cat),
            seq AS (SELECT session_id, cat, ROW_NUMBER() OVER (PARTITION BY session_id ORDER BY first_at, cat) AS rn FROM first_seen)';

        $totals = collect(DB::select($with.' SELECT cat, COUNT(*) AS sessions FROM seq GROUP BY cat ORDER BY sessions DESC LIMIT 12', $union->getBindings()))->pluck('sessions', 'cat');
        $pairs  = collect(DB::select(
            $with.' SELECT a.cat AS a, b.cat AS b, COUNT(*) AS sessions FROM seq a JOIN seq b ON b.session_id = a.session_id AND b.rn = a.rn + 1
                WHERE a.cat <> b.cat GROUP BY a.cat, b.cat HAVING COUNT(*) >= ? ORDER BY sessions DESC LIMIT 60',
            array_merge($union->getBindings(), [$min]),
        ));

        $labels = InterestTrends::labels('category', array_merge($totals->keys()->all(), $pairs->pluck('b')->all()));
        $items  = [];

        foreach ($pairs->groupBy('a') as $a => $rows) {
            if (! isset($labels[(string) $a], $totals[$a])) {
                continue;
            }

            $next = $rows->filter(fn ($r): bool => isset($labels[(string) $r->b]))->take(3)->map(fn ($r): array => [
                'id' => 'category:'.$r->b, 'label' => $labels[(string) $r->b]['label'], 'sessions' => (int) $r->sessions, 'share' => round((int) $r->sessions / (int) $totals[$a], 4),
            ])->values()->all();

            if ($next !== []) {
                $items[] = ['id' => 'category:'.$a, 'label' => $labels[(string) $a]['label'], 'sessions' => (int) $totals[$a], 'next' => $next];
            }
        }

        usort($items, fn (array $a, array $b): int => $b['sessions'] <=> $a['sessions']);

        return ['items' => array_slice($items, 0, 8), 'min_sessions' => $min, 'bought_after' => self::boughtAfter($to)];
    }

    /**
     * „După ce cumpără din A, cumpără din B”: perechi de categorii din comenzi succesive ale aceluiași cont, ultimele 12 luni; se păstrează doar
     * perechile cu cel puțin `pairs_min_buyers` cumpărători, ca totaluri (nimic pe persoană).
     *
     * @return array<string, mixed>
     */
    private static function boughtAfter(CarbonImmutable $to): array
    {
        $min   = max(2, (int) config('nova-ai-report.interests.pairs_min_buyers', 10));
        $since = $to->subDays(364)->format('Y-m-d').' 00:00:00';

        $cancelled = self::notCancelledSql('o');
        $oc        = "WITH oc AS (SELECT o.user_id, o.id AS order_id, o.created_at, p.category_id AS cat FROM site_orders o
                JOIN site_orders_items i ON i.order_id = o.id AND i.deleted_at IS NULL
                JOIN site_products_items pi ON pi.id = i.productitem_id JOIN site_products p ON p.id = pi.product_id
                WHERE o.deleted_at IS NULL AND o.user_id IS NOT NULL AND o.created_at >= ? AND p.category_id IS NOT NULL AND {$cancelled}
                GROUP BY o.user_id, o.id, o.created_at, p.category_id),
            ord AS (SELECT user_id, order_id, DENSE_RANK() OVER (PARTITION BY user_id ORDER BY created_at, order_id) AS rk FROM (SELECT DISTINCT user_id, order_id, created_at FROM oc) x)";

        $pairs = DB::select(
            $oc.' SELECT a.cat AS a, b.cat AS b, COUNT(DISTINCT a.user_id) AS buyers FROM oc a JOIN ord ra ON ra.order_id = a.order_id
                JOIN ord rb ON rb.user_id = ra.user_id AND rb.rk = ra.rk + 1 JOIN oc b ON b.order_id = rb.order_id
                WHERE a.cat <> b.cat GROUP BY a.cat, b.cat HAVING COUNT(DISTINCT a.user_id) >= ? ORDER BY buyers DESC LIMIT 12',
            [$since, $min],
        );

        $labels = InterestTrends::labels('category', array_merge(array_column($pairs, 'a'), array_column($pairs, 'b')));
        $items  = [];

        foreach ($pairs as $row) {
            if (isset($labels[(string) $row->a], $labels[(string) $row->b])) {
                $items[] = ['a' => $labels[(string) $row->a]['label'], 'b' => $labels[(string) $row->b]['label'], 'buyers' => (int) $row->buyers];
            }
        }

        return ['items' => $items, 'min_buyers' => $min];
    }

    /**
     * Produse cumpărate împreună (aceeași comandă), fără perechile structurale (un pachet și produsele din el).
     *
     * @return array<string, mixed>
     */
    private static function together(int $days, CarbonImmutable $to): array
    {
        $period = self::period($days, $to);
        $min    = max(2, (int) config('nova-ai-report.interests.pairs_min_orders', 3));

        $rows = DB::select(
            'SELECT pa.product_id AS a, pb.product_id AS b, COUNT(DISTINCT ia.order_id) AS orders
             FROM site_orders_items ia
             JOIN site_orders_items ib ON ib.order_id = ia.order_id AND ib.productitem_id > ia.productitem_id AND ib.deleted_at IS NULL
             JOIN site_orders o ON o.id = ia.order_id
             JOIN site_products_items pa ON pa.id = ia.productitem_id JOIN site_products_items pb ON pb.id = ib.productitem_id
             WHERE ia.deleted_at IS NULL AND o.deleted_at IS NULL AND '.self::notCancelledSql('o').' AND o.created_at BETWEEN ? AND ? AND pa.product_id <> pb.product_id
             GROUP BY pa.product_id, pb.product_id HAVING COUNT(DISTINCT ia.order_id) >= ? ORDER BY orders DESC LIMIT 40',
            [...InterestTrends::range($period['from'], $period['to']), $min],
        );

        $ids     = array_values(array_unique(array_merge(array_column($rows, 'a'), array_column($rows, 'b'))));
        $bundles = [];

        foreach (DB::table('site_products')->whereIn('id', $ids)->where('is_bundle', 1)->get(['id', 'bundle_items']) as $bundle) {
            $itemIds = [];

            foreach ((array) json_decode((string) $bundle->bundle_items, true) as $entry) {
                if (isset($entry['fields']['product_item_id'])) {
                    $itemIds[] = (int) $entry['fields']['product_item_id'];
                }
            }

            $bundles[(int) $bundle->id] = $itemIds === [] ? [] : DB::table('site_products_items')->whereIn('id', $itemIds)->pluck('product_id')->map(fn ($id): int => (int) $id)->all();
        }

        $info  = self::productInfo($ids);
        $pairs = [];

        foreach ($rows as $row) {
            $a = (int) $row->a;
            $b = (int) $row->b;

            if (in_array($b, $bundles[$a] ?? [], true) || in_array($a, $bundles[$b] ?? [], true)) {
                continue;
            }

            $pairs[] = ['a' => $info[$a]['title'] ?? ('#'.$a), 'b' => $info[$b]['title'] ?? ('#'.$b), 'a_url' => $info[$a]['url'] ?? null, 'b_url' => $info[$b]['url'] ?? null, 'orders' => (int) $row->orders];
        }

        return ['items' => array_slice($pairs, 0, 10), 'min_orders' => $min];
    }

    /**
     * Interese rămase în coșuri începute și neterminate: sesiunile cu produs adăugat în coș și fără comandă, pe categorie, cu valoarea estimată.
     *
     * @return array<string, mixed>
     */
    private static function carts(int $days, string $device, string $visitor, CarbonImmutable $to): array
    {
        $period    = self::period($days, $to);
        $purchases = InternalTraffic::events('pe')->where('pe.event_name', 'purchase')->whereNotNull('pe.session_id')
            ->whereBetween('pe.created_at', InterestTrends::range($period['from'], $period['to']))->selectRaw('DISTINCT pe.session_id');

        $rows = self::events($period['from'], $period['to'], $device, $visitor)
            ->join('site_products as p', 'p.id', '=', 'e.product_id')
            ->leftJoinSub($purchases, 'pu', 'pu.session_id', '=', 'e.session_id')
            ->where('e.event_name', 'add_to_cart')->whereNotNull('p.category_id')->whereNotNull('e.session_id')
            ->groupBy('p.category_id')
            ->selectRaw('p.category_id AS k, COUNT(DISTINCT e.session_id) AS carts,
                COUNT(DISTINCT CASE WHEN pu.session_id IS NULL THEN e.session_id END) AS open_carts,
                COALESCE(SUM(CASE WHEN pu.session_id IS NULL THEN e.numeric_value END), 0) AS value')
            ->orderByDesc('open_carts')->limit(12)->get();

        $labels = InterestTrends::labels('category', $rows->pluck('k')->all());
        $items  = [];

        foreach ($rows as $row) {
            if (isset($labels[(string) $row->k]) && (int) $row->open_carts > 0) {
                $items[] = [
                    'id'    => 'category:'.$row->k, 'label' => $labels[(string) $row->k]['label'], 'carts' => (int) $row->carts, 'open' => (int) $row->open_carts,
                    'share' => (int) $row->carts > 0 ? round((int) $row->open_carts / (int) $row->carts, 4) : null, 'value' => round((float) $row->value, 2),
                ];
            }
        }

        return ['items' => $items];
    }

    /**
     * Segmente de preț în interiorul unei categorii (pe cvartilele prețurilor actuale ale categoriei): produse, vizualizări, unități și venit pe segment.
     *
     * @return array<string, mixed>
     */
    private static function priceBands(int $days, ?string $node, CarbonImmutable $to): array
    {
        $period  = self::period($days, $to);
        $nodes   = array_values(array_filter(InterestTrends::overview($days, 'all', 'all', false, $to)['nodes'], fn (array $n): bool => $n['dimension'] === 'category'));
        $options = array_map(fn (array $n): array => ['id' => $n['id'], 'label' => $n['label']], $nodes);

        $chosen = $node !== null && str_starts_with($node, 'category:') ? $node : ($nodes[0]['id'] ?? null);

        if ($chosen === null) {
            return ['options' => $options, 'node' => null, 'bands' => []];
        }

        $category = (int) substr($chosen, 9);
        $prices   = DB::table('site_products as p')->join('site_products_items as i', 'i.product_id', '=', 'p.id')
            ->where('p.category_id', $category)->where('p.is_active', 1)->whereNull('p.deleted_at')->where('i.is_active', 1)->whereNull('i.deleted_at')->where('i.price', '>', 0)
            ->groupBy('p.id')->selectRaw('p.id, MIN(i.price) AS price')->pluck('price', 'id')->map(fn ($v): float => (float) $v)->all();

        if (count($prices) < 8) {
            return ['options' => $options, 'node' => $chosen, 'bands' => [], 'too_few' => count($prices)];
        }

        $sorted = array_values($prices);
        sort($sorted);
        $q      = fn (float $p): float => $sorted[(int) floor(($p) * (count($sorted) - 1))];
        $cuts   = [$q(0.25), $q(0.5), $q(0.75)];
        $bandOf = fn (float $price): int => $price <= $cuts[0] ? 0 : ($price <= $cuts[1] ? 1 : ($price <= $cuts[2] ? 2 : 3));

        $activity = DB::table('kpi_daily_products')->whereIn('product_id', array_keys($prices))
            ->whereBetween('date', [$period['from']->toDateString(), $period['to']->toDateString()])
            ->groupBy('product_id')->selectRaw('product_id, SUM(views) AS views, SUM(units_sold) AS units, SUM(revenue) AS revenue')->get()->keyBy('product_id');

        $bands = array_fill(0, 4, ['products' => 0, 'views' => 0, 'units' => 0, 'revenue' => 0.0]);

        foreach ($prices as $id => $price) {
            $b = $bandOf($price);
            $bands[$b]['products']++;
            $bands[$b]['views']   += (int) ($activity[$id]->views ?? 0);
            $bands[$b]['units']   += (int) ($activity[$id]->units ?? 0);
            $bands[$b]['revenue'] += (float) ($activity[$id]->revenue ?? 0);
        }

        $totalViews = max(1, array_sum(array_column($bands, 'views')));
        $totalUnits = max(1, array_sum(array_column($bands, 'units')));
        $ranges     = [[min($sorted), $cuts[0]], [$cuts[0], $cuts[1]], [$cuts[1], $cuts[2]], [$cuts[2], max($sorted)]];

        return [
            'options' => $options, 'node' => $chosen,
            'bands'   => array_map(fn (array $band, int $i): array => [
                'from'        => round($ranges[$i][0], 2), 'to' => round($ranges[$i][1], 2), 'products' => $band['products'],
                'views_share' => round($band['views'] / $totalViews, 4), 'units_share' => round($band['units'] / $totalUnits, 4), 'revenue' => round($band['revenue'], 2),
            ], $bands, array_keys($bands)),
        ];
    }

    /**
     * Interesul pe județ (din localizarea IP a sesiunii: țară și județ în `kpi_sessions`) și „unde se livrează” din județul comenzilor.
     * Sesiunile fără localizare intră la „necunoscut”, cu ponderea lor.
     *
     * @return array<string, mixed>
     */
    private static function region(int $days, string $device, string $visitor, CarbonImmutable $to): array
    {
        $period   = self::period($days, $to);
        $hasGeo   = Schema::hasColumn('kpi_sessions', 'region') && Schema::hasColumn('kpi_sessions', 'country');
        $delivery = DB::table('site_orders_shipping as sh')->join('site_orders as o', 'o.id', '=', 'sh.order_id')
            ->whereNull('sh.deleted_at')->whereNull('o.deleted_at')->whereRaw(self::notCancelledSql('o'))->whereNotNull('sh.region')->where('sh.region', '<>', '')
            ->whereBetween('o.created_at', InterestTrends::range($period['from'], $period['to']))
            ->groupBy('sh.region')->selectRaw('sh.region AS region, COUNT(DISTINCT o.id) AS orders')->get();
        $merged    = self::mergeRegions($delivery, 'orders');
        $ordersAll = array_sum($merged);
        $shipping  = [];

        foreach (array_slice($merged, 0, 12, true) as $name => $orders) {
            $shipping[] = ['region' => (string) $name, 'orders' => $orders, 'share' => $ordersAll > 0 ? round($orders / $ordersAll, 4) : 0.0];
        }

        $facts    = $hasGeo ? self::facts('category', $period['from'], $period['to'], $device, $visitor) : null;

        if ($facts === null) {
            return ['geo' => false, 'shipping' => $shipping, 'regions' => [], 'unknown_share' => null];
        }

        $base  = fn (): Builder => (clone $facts)->leftJoin('kpi_sessions as ks', 'ks.session_id', '=', 'f.session_id')->whereNotNull('f.session_id');
        $all   = (int) $base()->selectRaw('COUNT(DISTINCT f.session_id) AS n')->value('n');
        $known = $base()->whereNotNull('ks.region')->where('ks.region', '<>', '')->groupBy('ks.region')
            ->selectRaw('ks.region AS region, COUNT(DISTINCT f.session_id) AS sessions')->orderByDesc('sessions')->limit(40)->get();
        $withGeo = (int) $base()->whereNotNull('ks.region')->where('ks.region', '<>', '')->selectRaw('COUNT(DISTINCT f.session_id) AS n')->value('n');

        $keys   = array_column(array_filter(InterestTrends::overview($days, $device, $visitor, false, $to)['nodes'], fn (array $n): bool => $n['dimension'] === 'category'), 'key');
        $labels = InterestTrends::labels('category', $keys);
        $per    = $keys === [] || $known->isEmpty() ? collect() : $base()->whereIn('ks.region', $known->pluck('region'))->whereIn('f.dim_key', $keys)
            ->groupBy('ks.region', 'f.dim_key')->selectRaw('ks.region AS region, f.dim_key AS k, COUNT(DISTINCT f.session_id) AS sessions')->get()->groupBy('region');

        $merged = [];

        foreach ($known as $r) {
            $name              = self::regionName((string) $r->region);
            $merged[$name] ??= ['sessions' => 0, 'raw' => []];
            $merged[$name]['sessions'] += (int) $r->sessions;
            $merged[$name]['raw'][] = $r->region;
        }

        uasort($merged, fn (array $x, array $y): int => $y['sessions'] <=> $x['sessions']);

        $regions = [];

        foreach (array_slice($merged, 0, 12, true) as $name => $part) {
            $perKey = [];

            foreach ($part['raw'] as $raw) {
                foreach ($per->get($raw, collect()) as $x) {
                    $perKey[(string) $x->k] = ($perKey[(string) $x->k] ?? 0) + (int) $x->sessions;
                }
            }

            arsort($perKey);

            $regions[] = [
                'region'    => (string) $name, 'sessions' => $part['sessions'], 'share' => $all > 0 ? round($part['sessions'] / $all, 4) : 0.0,
                'interests' => array_map(fn ($k): string => $labels[(string) $k]['label'] ?? (string) $k, array_slice(array_keys($perKey), 0, 2)),
            ];
        }

        return [
            'geo'           => true, 'regions' => $regions, 'shipping' => $shipping, 'interested_sessions' => $all,
            'unknown_share' => $all > 0 ? round(($all - $withGeo) / $all, 4) : null,
            'attribution'   => 'Localizare IP: DB-IP.com',
        ];
    }

    /**
     * Interesul pe limba vizitatorului (`kpi_sessions.language`, altfel `site_locale`); apare doar dacă mai mult de o limbă are date.
     *
     * @return array<string, mixed>
     */
    private static function language(int $days, string $device, string $visitor, CarbonImmutable $to): array
    {
        $period = self::period($days, $to);
        $facts  = self::facts('category', $period['from'], $period['to'], $device, $visitor);

        if ($facts === null) {
            return ['show' => false, 'languages' => []];
        }

        $lang = "LOWER(SUBSTRING(COALESCE(NULLIF(ks.language, ''), NULLIF(ks.site_locale, '')), 1, 2))";
        $base = fn (): Builder => (clone $facts)->join('kpi_sessions as ks', 'ks.session_id', '=', 'f.session_id')->whereRaw("{$lang} IS NOT NULL");

        $rows = $base()->groupByRaw($lang)->selectRaw("{$lang} AS lang, COUNT(DISTINCT f.session_id) AS sessions")->orderByDesc('sessions')->limit(8)->get();

        if ($rows->count() < 2) {
            return ['show' => false, 'languages' => []];
        }

        $total  = max(1, (int) $rows->sum('sessions'));
        $keys   = array_column(array_slice(array_values(array_filter(InterestTrends::overview($days, $device, $visitor, false, $to)['nodes'], fn (array $n): bool => $n['dimension'] === 'category')), 0, 5), 'key');
        $labels = InterestTrends::labels('category', $keys);
        $per    = $keys === [] ? collect() : $base()->whereIn('f.dim_key', $keys)->groupByRaw("{$lang}, f.dim_key")
            ->selectRaw("{$lang} AS lang, f.dim_key AS k, COUNT(DISTINCT f.session_id) AS sessions")->get()->groupBy('k');

        $interests = [];

        foreach ($keys as $key) {
            if (! isset($labels[$key])) {
                continue;
            }

            $parts       = $per->get($key, collect());
            $sum         = max(1, (int) $parts->sum('sessions'));
            $interests[] = ['label' => $labels[$key]['label'], 'languages' => $parts->sortByDesc(fn ($x): int => (int) $x->sessions)->take(3)
                ->map(fn ($x): array => ['lang' => (string) $x->lang, 'share' => round((int) $x->sessions / $sum, 4)])->values()->all()];
        }

        return [
            'show'      => true, 'interests' => $interests,
            'languages' => $rows->map(fn ($r): array => ['lang' => (string) $r->lang, 'sessions' => (int) $r->sessions, 'share' => round((int) $r->sessions / $total, 4)])->all(),
        ];
    }

    /**
     * Pentru interesele cu atenție mare și conversie mică: semnalele paginilor lor (clicuri furioase, defilare 75%, timp petrecut), din
     * `kpi_daily_pages`, pe produsele categoriei (`/p/{id|slug}`) și pagina categoriei (`/cat/{id}`). Indicii, nu verdicte.
     *
     * @return array<string, mixed>
     */
    private static function signals(int $days, string $device, string $visitor, CarbonImmutable $to): array
    {
        $period   = self::period($days, $to);
        $overview = InterestTrends::overview($days, $device, $visitor, false, $to);
        $targets  = array_values(array_filter($overview['matrix'], fn (array $m): bool => $m['opportunity']));

        if ($targets === []) {
            return ['items' => [], 'average' => null];
        }

        $minViews = max(1, (int) config('nova-ai-report.interests.min_page_views', 30));
        $pages    = DB::table('kpi_daily_pages')->whereBetween('date', [$period['from']->toDateString(), $period['to']->toDateString()])
            ->where(fn ($q) => $q->where('page_url', 'like', '/p/%')->orWhere('page_url', 'like', '/cat/%'))
            ->groupBy('page_url')->selectRaw('page_url, SUM(views) AS views, SUM(rage_clicks) AS rage, SUM(scroll_75) AS scroll, SUM(engagement_seconds) AS seconds')->get();

        $slugs   = [];
        $slugIds = [];

        foreach ($pages as $page) {
            if (preg_match('#^/p/([^/?\#]+)#', (string) $page->page_url, $m) && ! ctype_digit($m[1])) {
                $slugs[] = rawurldecode($m[1]);
            }
        }

        if ($slugs !== []) {
            $slugIds = DB::table('site_products_trans')->whereIn('slug', array_unique($slugs))->pluck('product_id', 'slug')->all();
        }

        $productIds = [];

        foreach ($pages as $page) {
            if (preg_match('#^/p/([^/?\#]+)#', (string) $page->page_url, $m)) {
                $productIds[$page->page_url] = ctype_digit($m[1]) ? (int) $m[1] : (int) ($slugIds[rawurldecode($m[1])] ?? 0);
            }
        }

        $categories = DB::table('site_products')->whereIn('id', array_filter(array_values($productIds)))->pluck('category_id', 'id');
        $acc        = [];
        $overall    = ['views' => 0, 'rage' => 0, 'scroll' => 0, 'seconds' => 0];

        foreach ($pages as $page) {
            $category = null;

            if (isset($productIds[$page->page_url])) {
                $category = $categories[$productIds[$page->page_url]] ?? null;
            } elseif (preg_match('#^/cat/(\d+)#', (string) $page->page_url, $m)) {
                $category = (int) $m[1];
            }

            if ($category === null) {
                continue;
            }

            foreach (['views', 'rage', 'scroll', 'seconds'] as $field) {
                $acc[(int) $category][$field] = ($acc[(int) $category][$field] ?? 0) + (int) $page->{$field};
                $overall[$field] += (int) $page->{$field};
            }
        }

        $avg = fn (array $r): array => [
            'rage_per_100' => $r['views'] > 0 ? round($r['rage'] / $r['views'] * 100, 2) : null,
            'scroll_rate'  => $r['views'] > 0 ? round($r['scroll'] / $r['views'], 4) : null,
            'seconds'      => $r['views'] > 0 ? round($r['seconds'] / $r['views'], 1) : null,
        ];
        $average = $overall['views'] >= $minViews ? $avg($overall) : null;
        $items   = [];

        foreach ($targets as $target) {
            $row = $acc[(int) substr($target['id'], 9)] ?? null;

            if ($row === null || $row['views'] < $minViews) {
                $items[] = ['id' => $target['id'], 'label' => $target['label'], 'views' => $row['views'] ?? 0, 'hints' => [], 'enough' => false];

                continue;
            }

            $m     = $avg($row);
            $hints = [];

            if ($average !== null) {
                if ($m['rage_per_100'] !== null && $average['rage_per_100'] !== null && $m['rage_per_100'] > $average['rage_per_100'] * 1.5 && $m['rage_per_100'] > 0.5) {
                    $hints[] = 'rage';
                }

                if ($m['scroll_rate'] !== null && $average['scroll_rate'] !== null && $m['scroll_rate'] < $average['scroll_rate'] * 0.75) {
                    $hints[] = 'scroll';
                }

                if ($m['seconds'] !== null && $average['seconds'] !== null && $m['seconds'] < $average['seconds'] * 0.75) {
                    $hints[] = 'time';
                }
            }

            $items[] = ['id' => $target['id'], 'label' => $target['label'], 'views' => $row['views'], 'metrics' => $m, 'hints' => $hints, 'enough' => true];
        }

        return ['items' => $items, 'average' => $average, 'min_views' => $minViews];
    }
}
