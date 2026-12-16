<?php

namespace Concept24\NovaAiReport\Services;

/**
 * Stores SQL "recipes" that mirror the calculations performed by the existing
 * Nova CMS report resources. The BI Agent calls `get_report_recipe(report)`
 * when the user references one of these reports by name and adapts the SQL
 * to the requested filters/granularity.
 */
class NovaReportRecipes
{
    /** @var list<string> */
    public const REPORTS = ['sales_report', 'product_sales_report', 'abandoned_carts'];

    /**
     * @return array{ok:bool,report?:string,recipe?:array<string,mixed>,available?:list<string>,error?:string}
     */
    public function get(string $report): array
    {
        $report = strtolower(trim($report));
        $report = match ($report) {
            'sales-report', 'sales-reports', 'raport-comenzi', 'sales'                                            => 'sales_report',
            'product-sales-report', 'product-sales-reports', 'raport-produse', 'product-sales'                    => 'product_sales_report',
            'abandoned-cart', 'abandoned-carts', 'cosuri-abandonate'                                              => 'abandoned_carts',
            default                                                                                               => $report,
        };

        $locale = app()->getLocale() ?: 'ro';

        return match ($report) {
            'sales_report'         => ['ok' => true, 'report' => $report, 'recipe' => $this->salesReport()],
            'product_sales_report' => ['ok' => true, 'report' => $report, 'recipe' => $this->productSalesReport($locale)],
            'abandoned_carts'      => ['ok' => true, 'report' => $report, 'recipe' => $this->abandonedCarts()],
            default                => [
                'ok'        => false,
                'error'     => "Unknown report '{$report}'.",
                'available' => self::REPORTS,
            ],
        };
    }

    /**
     * Compact one-line summary block for the system prompt.
     */
    public function summaryForPrompt(): string
    {
        return implode("\n", [
            '- `sales_report` (CMS: *Raport Comenzi*, `admin/cms/resources/sales-reports`) — agregate `site_orders` pe zi/săptămână/lună (vânzări, comenzi, transport gratuit, statusuri-cheie).',
            '- `product_sales_report` (fostul *Raport Produse* din CMS; pe produs, în Analist BI › Produse) — top produse după unități/valoare din `site_orders_items` + alerte stoc care așteaptă + favorite + stoc.',
            '- `abandoned_carts` (CMS: *Coșuri abandonate*, `admin/cms/resources/abandoned-carts`) — `cart_storage` filtrat după regula CMS (id LIKE `%cart_items`, cart_data ne-gol, neactualizat de N ore).',
        ]);
    }

    /**
     * @return array<string,mixed>
     */
    private function salesReport(): array
    {
        return [
            'cms_path'     => 'admin/cms/resources/sales-reports',
            'description'  => 'Agregate de comenzi pe perioadă (zi / săptămână / lună). Reproduce SalesReport::indexQuery (App\\Nova\\SalesReport).',
            'source_table' => 'site_orders',
            'group_by'     => 'periodă (DATE_FORMAT created_at) — implicit `month`; alternativă `day` sau YEARWEEK pentru `week`',
            'metrics'      => [
                ['column' => 'comenzi_total', 'formula' => 'COUNT(*)'],
                ['column' => 'vanzari_total', 'formula' => 'SUM(total_value)'],
                ['column' => 'valoare_medie_comanda', 'formula' => 'AVG(total_value)'],
                ['column' => 'unitati_totale', 'formula' => 'SUM(total_qty)'],
                ['column' => 'unitati_medii_comanda', 'formula' => 'AVG(total_qty)'],
                ['column' => 'comenzi_transport_gratuit', 'formula' => 'SUM(CASE WHEN shipping_value = 0 THEN 1 ELSE 0 END)'],
                ['column' => 'comenzi_noi', 'formula' => "COUNT(CASE WHEN order_status_slug = 'comanda-noua' THEN 1 END)"],
                ['column' => 'comenzi_livrate', 'formula' => "COUNT(CASE WHEN order_status_slug = 'livrata' THEN 1 END)"],
                ['column' => 'comenzi_anulate', 'formula' => "COUNT(CASE WHEN order_status_slug = 'anulata' THEN 1 END)"],
            ],
            'filters'     => ['created_at BETWEEN :from AND :to', 'group_by_period (day|week|month)'],
            'example_sql' => <<<'SQL'
SELECT
  DATE_FORMAT(o.created_at, '%Y-%m')                                AS perioada,
  COUNT(*)                                                          AS comenzi_total,
  SUM(o.total_value)                                                AS vanzari_total,
  AVG(o.total_value)                                                AS valoare_medie_comanda,
  SUM(o.total_qty)                                                  AS unitati_totale,
  AVG(o.total_qty)                                                  AS unitati_medii_comanda,
  SUM(CASE WHEN o.shipping_value = 0 THEN 1 ELSE 0 END)             AS comenzi_transport_gratuit,
  COUNT(CASE WHEN os.slug = 'comanda-noua' THEN 1 END)              AS comenzi_noi,
  COUNT(CASE WHEN os.slug = 'livrata'      THEN 1 END)              AS comenzi_livrate,
  COUNT(CASE WHEN os.slug = 'anulata'      THEN 1 END)              AS comenzi_anulate
FROM site_orders o
LEFT JOIN site_orders_status os ON os.id = o.order_status_id
WHERE o.created_at BETWEEN :from AND :to
GROUP BY perioada
ORDER BY perioada DESC;
SQL,
            'notes' => [
                'Pentru zi: `DATE_FORMAT(created_at, "%Y-%m-%d")`. Pentru săptămână: `YEARWEEK(created_at)`.',
                'Statusurile sunt rezolvate prin slug în `site_orders_status` (CMS folosește IDs cache-uite din slugs `comanda-noua`/`livrata`/`anulata`).',
                'Reține: în CMS coloana este afișată ca `Total sales` (RON), `Items/Order` (decimal), etc. — folosește alias-uri RO la output.',
            ],
        ];
    }

    /**
     * @return array<string,mixed>
     */
    private function productSalesReport(string $locale): array
    {
        return [
            'cms_path'     => 'admin/cms/nova-ai-report',
            'description'  => 'Top produse după vânzări — agregate la nivel de variantă (`productitem_id`) + alerte stoc care așteaptă + favorite + stoc curent. Fostul „Raport Produse” din CMS; în Analist BI › Produse cifrele sunt pe produs, din rollup-ul KPI (`kpi_daily_products`).',
            'source_table' => 'site_orders_items',
            'group_by'     => 'site_orders_items.productitem_id (variantă)',
            'metrics'      => [
                ['column' => 'nr_comenzi', 'formula' => 'COUNT(DISTINCT site_orders_items.order_id)'],
                ['column' => 'unitati_vandute', 'formula' => 'SUM(site_orders_items.quantity)'],
                ['column' => 'unitati_medii_per_comanda', 'formula' => 'AVG(site_orders_items.quantity)'],
                ['column' => 'valoare_comenzi', 'formula' => 'SUM(site_orders_items.subtotal_net)'],
                ['column' => 'stoc_disponibil', 'formula' => 'site_products_items.quantity'],
                ['column' => 'nr_alerte_stoc', 'formula' => '(SELECT COUNT(*) FROM site_products_items_stock_alerts WHERE product_item_id = site_products_items.id AND deleted_at IS NULL)'],
                ['column' => 'nr_wishlist', 'formula' => '(SELECT COALESCE(SUM(add_to_wishlist), 0) FROM kpi_daily_products WHERE product_id = site_products_items.product_id)'],
            ],
            'filters'     => ['site_orders.created_at BETWEEN :from AND :to', 'category_id', 'stock_status'],
            'example_sql' => <<<SQL
SELECT
  pt.title                                          AS produs,
  oi.sku                                            AS sku,
  COUNT(DISTINCT oi.order_id)                       AS nr_comenzi,
  SUM(oi.quantity)                                  AS unitati_vandute,
  SUM(oi.subtotal_net)                              AS valoare_comenzi,
  AVG(oi.quantity)                                  AS unitati_medii_per_comanda,
  pi.quantity                                       AS stoc_disponibil,
  (SELECT COUNT(*) FROM site_products_items_stock_alerts sa WHERE sa.product_item_id = pi.id AND sa.deleted_at IS NULL) AS nr_alerte_stoc,
  (SELECT COALESCE(SUM(k.add_to_wishlist), 0) FROM kpi_daily_products k
     WHERE k.product_id = pi.product_id)            AS nr_wishlist
FROM site_orders_items oi
JOIN site_orders          o  ON o.id  = oi.order_id
JOIN site_products_items  pi ON pi.id = oi.productitem_id
JOIN site_products        p  ON p.id  = pi.product_id
JOIN site_products_trans  pt ON pt.product_id = p.id AND pt.locale = '{$locale}'
WHERE o.created_at BETWEEN :from AND :to
GROUP BY oi.productitem_id, pt.title, oi.sku, pi.quantity, pi.id
ORDER BY unitati_vandute DESC
LIMIT 50;
SQL,
            'notes' => [
                'CMS folosește `site_orders_items.productitem_id` direct (NU coloana polymorphic `itemable_id`). Agregarea este pe variantă, nu pe produs-părinte.',
                'Coloana `meta` din `site_orders_items` conține atributele variantei (mărime, culoare etc.) la momentul comenzii — folosește JSON_EXTRACT pentru detalii.',
                'Favoritele se numără pe produs, nu pe variantă (`kpi_daily_products.add_to_wishlist`): toate variantele unui produs au același `nr_wishlist`.',
                'Pentru a rola la nivel de produs-părinte: `GROUP BY p.id` în loc de `oi.productitem_id` și agregă SUM peste variante.',
            ],
        ];
    }

    /**
     * @return array<string,mixed>
     */
    private function abandonedCarts(): array
    {
        return [
            'cms_path'     => 'admin/cms/resources/abandoned-carts',
            'description'  => 'Coșuri abandonate — coșuri cu produse care nu au mai fost actualizate de N ore (config `ABANDONED_CART_HOURS`, default 24). Reproduce BasketDatabase::scopeAbandoned.',
            'source_table' => 'cart_storage',
            'filter_rules' => [
                "id LIKE '%cart_items'",
                "cart_data != 'a:0:{}'  -- coș ne-gol (PHP serialized empty array)",
                'updated_at < NOW() - INTERVAL :hours HOUR',
            ],
            'metrics' => [
                ['column' => 'nr_cosuri_abandonate', 'formula' => 'COUNT(*)'],
                ['column' => 'cu_cont', 'formula' => 'SUM(CASE WHEN user_id != 0 THEN 1 ELSE 0 END)'],
                ['column' => 'fara_cont', 'formula' => 'SUM(CASE WHEN user_id = 0 THEN 1 ELSE 0 END)'],
                ['column' => 'dimensiune_medie_cart_data', 'formula' => 'AVG(LENGTH(cart_data))'],
            ],
            'example_sql' => <<<'SQL'
SELECT
  cs.id                                                                     AS cart_id,
  CASE WHEN cs.user_id != 0 THEN 'cu cont' ELSE 'fara cont' END              AS tip_client,
  cs.user_id,
  u.email                                                                   AS email_client,
  cs.updated_at                                                             AS ultima_modificare,
  TIMESTAMPDIFF(HOUR, cs.updated_at, NOW())                                 AS ore_de_la_modificare,
  LENGTH(cs.cart_data)                                                      AS dimensiune_cart_data
FROM cart_storage cs
LEFT JOIN users u ON u.id = cs.user_id
WHERE cs.id LIKE '%cart_items'
  AND cs.cart_data != 'a:0:{}'
  AND cs.updated_at < DATE_SUB(NOW(), INTERVAL 24 HOUR)
ORDER BY cs.updated_at DESC
LIMIT 100;
SQL,
            'notes' => [
                'IMPORTANT: `cart_data` este PHP-serializat (CartCollection); nu poți extrage produsele individuale prin SQL. Pentru detalii pe produs, ai nevoie de Eloquent (`BasketDatabase::abandoned()->get()->pluck("products_in_cart")`) — la cerere putem expune un tool dedicat.',
                'Configul `ABANDONED_CART_HOURS` se citește din `storage/app/settings.json`; default = 24h.',
                '`abandoned_mail_sent_at` indică dacă utilizatorul a primit deja email de recuperare coș.',
            ],
        ];
    }
}
