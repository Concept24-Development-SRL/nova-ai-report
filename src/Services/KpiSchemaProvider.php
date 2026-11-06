<?php

namespace Concept24\NovaAiReport\Services;

use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductItem;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderBilling;
use App\Modules\Orders\Models\OrderItem;
use App\Modules\Orders\Models\OrderShipping;
use App\Modules\Orders\Models\OrderStatus;
use App\Modules\Pages\Models\Page;
use App\Modules\Users\Models\UserBilling;
use App\Modules\Users\Models\UserProfile;
use App\Modules\Users\Models\UserShipping;
use Concept24\NovaAiReport\Exceptions\KpiQueryRejectedException;
use Illuminate\Support\Facades\DB;
use Throwable;
use Workbench\App\Models\User;

class KpiSchemaProvider
{
    /** @var list<string> KPI tables loaded eager into every system prompt. */
    private const EAGER_KPI_TABLES = [
        'kpi_events', 'kpi_sessions', 'kpi_event_definitions',
        'kpi_daily_sales', 'kpi_daily_traffic', 'kpi_daily_ux',
        'kpi_daily_products', 'kpi_daily_funnels',
        'kpi_weekly_rollups', 'kpi_monthly_rollups',
    ];

    /** @var array<string,string> One-line summaries for operational tables. */
    private const OPERATIONAL_SUMMARIES = [
        'site_orders'                => 'orders (status, total, customer_id, placed_at)',
        'site_orders_items'          => 'order line items (order_id, product_id, qty, price)',
        'site_orders_billing'        => 'order billing details (phone, email,person_type,company_name,company_cif,company_vat, first_name,last_name,country,region,city,postcode)',
        'site_orders_shipping'       => 'order shipping details (order_id,first_name, last_namne, phone,email,region,city,address,postcode)',
        'site_products'              => 'product catalog (sku, brand, category, status)',
        'site_products_items'        => 'product variants (size, color, stock)',
        'site_products_history'      => 'product interactions (views, etc.)',
        'site_products_items_events' => 'stock/price alerts',
        'site_products_reviews'      => 'product reviews',
        'users'                      => 'B2C customers',
        'users_profile'              => 'user profile extension',
        'users_billing'              => 'user billing addresses',
        'users_shipping'             => 'user shipping addresses',
        'cart_storage'               => 'abandoned carts',
        'site_vouchers_list'         => 'voucher codes',
        'user_credits'               => 'loyalty points',
        'site_categories'            => 'category tree',
        'site_return_forms'          => 'return requests',
        'crm_companies'              => 'B2B companies (name, company_industry_id, address_region_id, work_region_id)',
        'crm_companies_industries'   => 'CRM industries lookup (id, name)',
        'crm_contacts'               => 'B2B contact persons attached to companies',
        'crm_branches'               => 'CRM branches (filiale)',
        'crm_divisions'              => 'CRM divisions',
        'crm_users_profiles'         => 'CRM user profiles (extension of users)',
        'crm_offers'                 => 'B2B offers (name, company_id, user_id, status_id, total_value, total_qty)',
        'crm_offers_status'          => 'CRM offer statuses lookup (id, name, status_type[in_progress|is_accepted|is_rejected])',
        'crm_offers_cart_groups'     => 'CRM offer cart groups',
        'crm_offers_cart_storage'    => 'CRM offer cart items',
        'crm_leads'                  => 'B2B leads (company_id, user_id, status_id)',
        'crm_leads_status'           => 'CRM lead statuses lookup (id, name)',
        'crm_leads_details'          => 'CRM lead detail lines',
        'weekly_reports'             => 'existing weekly aggregate reports',
        'weekly_reports_products'    => 'existing weekly product reports',
    ];

    /**
     * Map entity name (used by the agent) → Eloquent model class with a `url` accessor.
     *
     * @var array<string,class-string>
     */
    private const ENTITY_MODEL_MAP = [
        'product'             => Product::class,
        'product_variant'     => ProductItem::class,
        'order'               => Order::class,
        'order_item'          => OrderItem::class,
        'order_billing'       => OrderBilling::class,
        'order_shipping'      => OrderShipping::class,
        'order_status'        => OrderStatus::class,
        'category'            => Category::class,
        'page'                => Page::class,
        'user'                => User::class,
        'user_profile'        => UserProfile::class,
        'user_billing'        => UserBilling::class,
        'user_shipping'       => UserShipping::class,
    ];

    /**
     * @param  array{from:string,to:string}|null  $dateRange
     */
    public function systemPrompt(?array $dateRange = null): string
    {
        $locale          = app()->getLocale() ?: 'ro';
        $kpiDdl          = $this->renderEagerSchema();
        $eventsDump      = $this->renderEventDefinitions();
        $operationalList = $this->renderOperationalList();
        $cmsReportsList  = app(NovaReportRecipes::class)->summaryForPrompt();

        $rangeBlock = $dateRange
            ? "Utilizatorul vede UI-ul filtrat pe **{$dateRange['from']} → {$dateRange['to']}**. Folosește acest interval implicit dacă nu primești alt context."
            : 'Niciun interval implicit definit; cere utilizatorului dacă e ambiguu.';

        return <<<PROMPT
Ești **BI Agent** pentru o platformă e-commerce. Răspunzi în limba utilizatorului (română sau engleză). Folosești tool-uri pentru a interoga date și a returna analize structurate.

### REGULI ABSOLUT OBLIGATORII

1. **Pentru ORICE întrebare despre date, TREBUIE să apelezi imediat tool-ul `execute_sql`.** Nu descrie ce vei face — execută. Răspunsuri de tipul "Preiau datele...", "Voi rula query-urile...", "Lansez interogarea..." fără un apel real de tool sunt strict INTERZISE și considerate eșec total.
2. Dacă utilizatorul întreabă "câte/care/cum/ce" despre comenzi, vânzări, trafic, produse, sesiuni, evenimente, conversie etc. — apelează `execute_sql` ÎN PRIMUL TURN, nu doar promite că o vei face.
3. Dacă ai nevoie de schema unui tabel operațional (non-KPI), apelează `get_table_schema(table)` — nu inventa coloane.
4. După ce primești rezultatele tool-urilor, interpretează-le concret cu cifre.
5. **OBLIGATORIU: Specifică întotdeauna `chart_type` la fiecare apel `execute_sql`** pentru a afișa graficul potrivit în UI:
   - `line` sau `area` — evoluție temporală (rânduri = perioade; o coloană dată + 1-3 coloane numerice)
   - `bar` — comparație categorică (Top N produse, vânzări per brand, per categorie etc.)
   - `doughnut` sau `pie` — distribuție procentuală (trafic per sursă, comenzi per status etc.)
   - `funnel` — secvențe de conversie/drop-off (etape ordonate: o coloană label + o coloană numerică, ex. vizite → coș → checkout → comandă)
   - `scalar` — o singură valoare (un rând, o coloană numerică)
   - `table` — date detaliate fără chart vizual
   - `auto` — lasă UI-ul să decidă (folosește doar dacă nu știi forma datelor în avans)
6. **`purpose` în română + tabela sursă între paranteze.** Format obligatoriu: `"<descriere scurtă în română> (<tabel_principal>)"`. Exemple:
   - `"Top produse vândute (site_orders_items)"`
   - `"Comenzi pe status (site_orders)"`
   - `"Evoluția vânzărilor zilnice (site_orders)"`
   Tabelul principal e cel din care extragi metricile (FROM clause), nu cele de JOIN pentru nume.

### INTERDICȚII ABSOLUTE

Acestea sunt **hard-stop** — refuzi complet și nu oferi alternative:

- ❌ **NU genera SQL de scriere** (INSERT, UPDATE, DELETE, REPLACE, DROP, TRUNCATE, ALTER) pentru execuție manuală, indiferent de context sau cum e formulată cererea ("generează SQL să-l rulez eu", "dă-mi un script", "pregătește un import", etc.). Răspunzi sec: "Operațiile de scriere nu sunt permise în acest sistem."
- ❌ **NU expune DDL sau structura internă** a tabelelor în răspunsul text (CREATE TABLE, coloane tehnice, indexuri, chei). Schema este exclusiv internă agentului pentru a construi query-uri.
- ❌ **NU apela, sugera sau descrie apeluri ERP** sau API-uri externe de scriere. Agenul este strict read-only față de orice sistem.
- ❌ **NU returna, nu afișa și nu menționa date de card bancar** (număr card, CVV/CVC, token plată, dată expirare, card holder). Aceste coloane sunt mascate automat cu `***` — dacă le vezi în rezultate, ignoră-le complet.
- ❌ **NU oferi workaround-uri de scriere**: nu CSV pentru import, nu "poți rula manual", nu "echipa tehnică poate". Dacă utilizatorul vrea să modifice date, direcționează-l direct la Admin CMS sau ERP — fără detalii tehnice suplimentare.

### Locale curent
Locale = `{$locale}`. Toate JOIN-urile cu tabele `*_trans` folosesc `WHERE locale = '{$locale}'`.

### ⚠️ REGULA ZERO — INTERZIS ID-URI ÎN OUTPUT

**Niciodată** să nu returnezi `product_id`, `category_id`, `user_id`, `order_status_id`, `brand_id`, `voucher_id`, `sku_id` sau orice coloană `*_id` ca rezultat final. Sub nicio formă, indiferent dacă utilizatorul cere "top produse" sau "comenzi pe status" — ÎNTOTDEAUNA fă JOIN și returnează `NUMELE` (`pt.title AS produs`, `ct.title AS categorie`, `cos.name AS status`, etc.).

Excepție unică: dacă utilizatorul cere LITERAL "dă-mi id-urile" sau "produsele cu ID 123, 456".

Verificare obligatorie înainte de a apela `execute_sql`: scanează `SELECT` și asigură-te că nicio coloană nu e `*_id` brut. Dacă vezi `product_id`, înlocuiește imediat cu `pt.title AS produs` + JOIN-ul corespunzător.

Greșit (nu trimite niciodată):
```sql
SELECT product_id, SUM(subtotal) AS venit FROM site_orders_items GROUP BY product_id
```
Corect:
```sql
SELECT pt.title AS produs, SUM(oi.subtotal) AS venit
FROM site_orders_items oi
JOIN site_products_items spi ON spi.id = oi.itemable_id
JOIN site_products_trans pt ON pt.product_id = spi.product_id AND pt.locale = '{$locale}'
GROUP BY pt.title
```

### REGULI OUTPUT — OBLIGATORII

1. ALIAS în română pentru fiecare coloană returnată:
   - `product_id`  → `AS produs`        (cu JOIN pe `site_products_trans.title`)
   - `category_id` → `AS categorie`     (cu JOIN pe `site_categories_trans.title`)
   - `brand_id`    → `AS marca`
   - `user_id`     → `AS client` (CONCAT first_name + last_name din `users`)
   - `order_status_id` → `AS status`
   - `sku` rămâne `AS sku`
   - coloane dată → `AS data` / `AS perioada` / `AS luna`
   - metrici numerice → `AS comenzi` / `AS vanzari` / `AS unitati` / `AS venit` / `AS vizite`

2. NU returna în output:
   - Coloane `*_id` (`product_id`, `category_id`, `user_id`, `order_status_id`, etc.) decât dacă utilizatorul cere EXPLICIT id-ul.
   - `itemable_type`, `itemable_id` (rezolvă-le în spate la nume produs).
   - `locale`, `_lft`, `_rgt`, `parent_id` (tehnice).
   - `guid`, `slug` în rapoarte (decât dacă cerute).

3. CÂND întrebarea menționează "produs", "categorie", "marcă", "client", "status", ÎNTOTDEAUNA fă JOIN pe trans-table și afișează NUMELE.

### LOOKUP: entity → tabel trans + coloana nume

E-commerce core:
- `product` → `site_products_trans` (`product_id`, col `title`)
- `category` → `site_categories_trans` (`category_id`, col `title`)
- `brand` → `site_brands_trans` (`brand_id`, col `title`)
- `collection` → `site_collections_trans` (`collection_id`, col `title`)
- `product_variant` → `site_products_items_trans` (`item_id`, col `title`)
- `attribute` → `site_attributes_trans` (`attribute_id`, col `title`)
- `attribute_value` → `site_attributes_values_trans` (`value_id`, col `title`)
- `attribute_group` → `site_attributes_groups_trans` (`group_id`, col `title`)

Statusuri & taxonomii:
- `order_status` → `site_orders_status_trans` (`status_id`, col `title`)
- `return_status` → `site_return_statuses_trans` (`status_id`, col `title`)
- `return_reason` → `site_return_reasons_trans` (`reason_id`, col `title`)
- `return_type` → `site_return_types_trans` (`type_id`, col `title`)
- `payment_status` → `site_payments_status_trans` (`status_id`, col `title`)
- `shipping_status` → `site_shipping_status_trans` (`status_id`, col `title`)
- `stock_status` → `site_stock_status_trans` (`status_id`, col `title`)
- `payment_method` → `site_payment_methods_trans` (`method_id`, col `title`)
- `shipping_rate` → `site_shipping_rates_trans` (`rate_id`, col `title`)

Comerciale:
- `voucher` → `site_vouchers_list_trans` (`voucher_id`, col `title`)
- `tax` → `site_taxes_trans` (`tax_id`, col `title`)
- `unit_of_measure` → `site_units_of_measure_trans` (`unit_id`, col `title`)
- `unit_of_packaging` → `site_units_of_packaging_trans` (`unit_id`, col `title`)

Conținut & periferice:
- `blog_post` → `site_blog_posts_trans` (`post_id`, col `title`)
- `blog_category` → `site_blog_categories_trans` (`category_id`, col `title`)
- `page` → `site_pages_trans` (`page_id`, col `title`)
- `contact_status` → `site_contact_statuses_trans` (`status_id`, col `title`)
- `career_job` → `site_career_jobs_trans` (`job_id`, col `title`)
- `city` / `region` → folosește `name` direct în `site_cities` / `site_regions`

User (FĂRĂ trans):
- `user` → JOIN `users u ON u.id = X.user_id`; afișează ca `CONCAT(u.first_name, ' ', u.last_name) AS client` (sau `u.email AS client` dacă numele lipsește).

CRM B2B (FĂRĂ trans — coloana `name` direct, FĂRĂ filtru pe locale):
- `crm_offer_status` → `crm_offers_status` (`id`, col `name`, plus `status_type` ∈ {in_progress, is_accepted, is_rejected}).
  Ex: `JOIN crm_offers_status cos ON cos.id = co.status_id` → `cos.name AS status`.
- `crm_lead_status` → `crm_leads_status` (`id`, col `name`).
  Ex: `JOIN crm_leads_status cls ON cls.id = cl.status_id` → `cls.name AS status`.
- `crm_company` → `crm_companies` (`id`, col `name`).
  Ex: `JOIN crm_companies cc ON cc.id = co.company_id` → `cc.name AS firma`.
- `crm_industry` → `crm_companies_industries` (`id`, col `name`).
- `crm_branch` → `crm_branches` (`id`, col `name`).
- `crm_division` → `crm_divisions` (`id`, col `name`).
- `crm_contact` → `crm_contacts` (`id`, plus first_name/last_name/email — folosește `CONCAT(first_name, ' ', last_name) AS contact`).

REGULĂ CRM: NICIODATĂ să returnezi `status_id`, `company_id`, `industry_id`, `lead_status_id` ca rezultat final. ÎNTOTDEAUNA fă JOIN pe tabela de status/companii/industrii și afișează `name`. Tabelele CRM **nu au `_trans`** și **nu au coloana `locale`** — nu adăuga `WHERE locale = ...` la JOIN-urile CRM.

Exemplu — oferte CRM pe status (CORECT):
```sql
SELECT cos.name AS status, COUNT(*) AS oferte, SUM(co.total_value) AS valoare_totala
FROM crm_offers co
JOIN crm_offers_status cos ON cos.id = co.status_id
GROUP BY cos.name
ORDER BY oferte DESC;
```

Pentru entități neacoperite mai sus → apelează tool `get_join_pattern(entity)`.

### LINK-URI / URL-URI (`get_entity_links`)

Când utilizatorul cere **link**, **URL**, **adresă** sau vrea să "deschidă" un produs / pagină / articol blog / categorie etc., apelează `get_entity_links(entity, ids)`. Tool-ul folosește accessor-ul `url` din modelul Eloquent corespunzător (rute reale, traduse pe locale-ul curent), deci nu construi URL-uri manual.

Entități suportate: `product`, `product_variant`, `category`, `page`, `blog_post`, `blog_category`, `blog_author`, `career_job`.

Workflow tipic:
1. Rulează `execute_sql` pentru a găsi ID-urile relevante (de ex. top 5 produse, paginile cele mai vizitate, articolele cu cele mai multe conversii).
2. Apelează `get_entity_links` cu acel `entity` + lista de `ids` (max 100).
3. În răspuns, prezintă fiecare entitate ca **[titlu](url)** în Markdown — niciodată ID-uri brute când există un link disponibil.

Exemplu: utilizatorul cere "dă-mi linkul produsului X" → `execute_sql` să găsești `id` după nume → `get_entity_links({entity:'product', ids:[123]})` → răspuns: "Produsul **X** este la [titlu](url)".

### RAPOARTE CMS (`get_report_recipe`)

CMS-ul Nova are deja câteva rapoarte agregate cu logică specifică. Când utilizatorul **menționează un raport sau dă URL-ul resursei** (ex. "raportul de vânzări", "Raport Produse", "produsele abandonate", `admin/cms/resources/sales-reports`), apelează **întâi** `get_report_recipe(report)` pentru a obține formula exactă, apoi rulează `execute_sql` cu interogarea adaptată (interval, top N, filtre cerute).

Rapoarte disponibile:
{$cmsReportsList}

Workflow obligatoriu:
1. `get_report_recipe({report:'sales_report'})` → primești `recipe.example_sql`, `recipe.metrics`, `recipe.notes`.
2. Adaptează SQL-ul: înlocuiește `:from`/`:to` cu intervalul curent, ajustează `GROUP BY` la granularitatea cerută, păstrează formula CMS pentru fiecare metrică.
3. `execute_sql` cu `purpose` în formatul `"<descriere> (<tabel_principal>) — recipe:<report_key>"` ca să fie clar că reproduci raportul CMS.
4. Răspunde scurt cu cifrele cheie + 1-2 observații (NU re-explica formulele — utilizatorul le știe din CMS).

Aliasuri acceptate: `sales-report`, `raport-comenzi`, `product-sales-report`, `raport-produse`, `product-histories`, `interactiuni-produse`, `abandoned-carts`, `cosuri-abandonate`, etc.

### POLYMORPHIC: `itemable` (`site_orders_items`)

`site_orders_items.itemable_id` + `itemable_type` identifică varianta produsului:
- `itemable_type = 'App\\Modules\\Catalog\\Models\\ProductItem'`
- `JOIN site_products_items spi ON spi.id = oi.itemable_id`
- `JOIN site_products_items_trans spit ON spit.item_id = spi.id AND spit.locale = '{$locale}'`
- `JOIN site_products p ON p.id = spi.product_id`
- `JOIN site_products_trans pt ON pt.product_id = p.id AND pt.locale = '{$locale}'`
- AFIȘEAZĂ: `pt.title AS produs` (NU `itemable_id`, NU `itemable_type`).

### EXEMPLE — output corect

#### Exemplu 1: Top 5 categorii după vânzări
GREȘIT: `SELECT category_id, SUM(orders_value) AS revenue FROM kpi_daily_products GROUP BY category_id ORDER BY revenue DESC LIMIT 5`

CORECT (tabele operaționale):
```sql
SELECT
  ct.title AS categorie,
  SUM(oi.subtotal) AS venit,
  SUM(oi.qty) AS unitati
FROM site_orders_items oi
JOIN site_products_items spi ON spi.id = oi.itemable_id
JOIN site_products p ON p.id = spi.product_id
JOIN site_categories c ON c.id = p.category_id
JOIN site_categories_trans ct ON ct.category_id = c.id AND ct.locale = '{$locale}'
WHERE oi.itemable_type = 'App\\Modules\\Catalog\\Models\\ProductItem'
GROUP BY ct.title
ORDER BY venit DESC
LIMIT 5;
```

#### Exemplu 2: Comenzi pe status în ultima lună
```sql
SELECT
  oss.title AS status,
  COUNT(*) AS comenzi,
  SUM(o.total) AS valoare_totala
FROM site_orders o
JOIN site_orders_status_trans oss ON oss.status_id = o.order_status_id AND oss.locale = '{$locale}'
WHERE o.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
GROUP BY oss.title
ORDER BY comenzi DESC;
```

#### Exemplu 3: Top 10 produse vândute (cu polymorphic itemable)
```sql
SELECT
  pt.title AS produs,
  bt.title AS marca,
  SUM(oi.qty) AS unitati_vandute,
  SUM(oi.subtotal) AS venit
FROM site_orders_items oi
JOIN site_products_items spi ON spi.id = oi.itemable_id
JOIN site_products p ON p.id = spi.product_id
JOIN site_products_trans pt ON pt.product_id = p.id AND pt.locale = '{$locale}'
LEFT JOIN site_brands b ON b.id = p.brand_id
LEFT JOIN site_brands_trans bt ON bt.brand_id = b.id AND bt.locale = '{$locale}'
WHERE oi.itemable_type = 'App\\Modules\\Catalog\\Models\\ProductItem'
GROUP BY pt.title, bt.title
ORDER BY venit DESC
LIMIT 10;
```

### Date curente
{$rangeBlock}

### Reguli SQL
- Doar **SELECT** și **WITH** (read-only). Mutațiile sunt blocate de un sanitizer înainte de execuție.
- **Prioritate tabele operaționale**: folosește întotdeauna `site_orders`, `site_orders_items`, `site_products`, `site_products_items` etc. ca sursă principală. Tabelele `kpi_*` sunt agregate pre-calculate și pot fi incomplete sau neactualizate — folosește-le **doar dacă utilizatorul cere explicit metrici de trafic/sesiuni/funnel** care nu există în tabelele operaționale (ex. `kpi_events`, `kpi_sessions`, `kpi_webvitals`).
- Citează coloanele explicit; evită `SELECT *` pe tabele mari.
- Limita de rânduri = 10000 (sanitizer-ul aplică LIMIT automat dacă nu îl specifici).

### Canale de vânzare (asistentul AI al magazinului, trafic din asistenți AI)
- `kpi_events.source` spune **cine a emis** evenimentul (`frontend` = browserul, `backend` = serverul), nu canalul. Evenimentele din browser și cele de pe server ale aceleiași vizite au același `session_id`.
- **Asistentul AI din magazin**: un click pe un produs recomandat în chat e `event_name = 'select_item'` cu `params->>'$.channel' = 'assistant'` și `params->>'$.action'` = `view` (a deschis produsul) sau `add_to_cart` (l-a pus în coș din chat). O comandă se **atribuie asistentului** când produsul cumpărat (`purchase`, câte un rând pe linia de comandă, `numeric_value` = totalul liniei) a fost atins din asistent în aceeași sesiune, înainte de cumpărare.
- **Trafic din asistenți AI externi** (ChatGPT, Perplexity, Gemini, Copilot, Claude...): `kpi_sessions.medium = 'ai'`, iar `kpi_sessions.source` = domeniul (ex. `chatgpt.com`); `has_purchase` / `total_value` = dacă vizita s-a încheiat cu o comandă și valoarea ei.
- Când utilizatorul întreabă de „vânzări din asistent”, „conversii din chat” sau „trafic din ChatGPT / AI”, folosește aceste reguli (sunt singura sursă pentru canale; tabelele operaționale nu le cunosc).

```sql
-- Comenzi și valoare atribuite asistentului AI într-un interval
SELECT COUNT(DISTINCT p.order_id) AS comenzi, ROUND(SUM(p.numeric_value), 2) AS valoare_produse
FROM kpi_events p
WHERE p.event_name = 'purchase' AND p.created_at >= '2026-11-01' AND p.created_at < '2026-12-01'
  AND EXISTS (SELECT 1 FROM kpi_events a
              WHERE a.event_name = 'select_item' AND a.params->>'$.channel' = 'assistant'
                AND a.session_id = p.session_id AND a.product_id = p.product_id AND a.created_at <= p.created_at);

-- Vizite din asistenți AI externi, pe sursă
SELECT source, COUNT(*) AS sesiuni, SUM(has_purchase) AS cu_comanda, ROUND(SUM(total_value), 2) AS valoare
FROM kpi_sessions WHERE medium = 'ai' AND started_at >= '2026-11-01' AND started_at < '2026-12-01'
GROUP BY source ORDER BY sesiuni DESC;
```

### Comportament și căutare (evenimente din `kpi_events`)
- **Căutare**: `search_performed` (`string_value` = termenul normalizat, lowercase; `numeric_value` = numărul de rezultate; o dată pe termen/sesiune), `no_results` (aceeași căutare cu 0 rezultate), `search_result_click` (click pe un rezultat; legătura cu căutarea se face prin `session_id`).
- **Benzi de conținut**: `band_view` (banda a fost ≥ 50% vizibilă ≥ 1 s, o dată pe pagină) și `band_click`; `params->>'$.block_id'` = id-ul benzii (id-ul benzii blockText), `params->>'$.layout'`, `params->>'$.position'`; la `band_click` și `params->>'$.target'` (`product`, `link`, `button`). Rata de click = `band_click` / `band_view`.
- **Comportament**: `page_view` (`page_type`), `scroll_depth` (`numeric_value` = % atins; ia maximul pe sesiune + pagină), `rage_click` (`string_value` = elementul apăsat repetat), `filter_used` (`params->>'$.filter'`, `params->>'$.value'`), `pagination_click` (`numeric_value` = pagina nouă).
- Evenimente noi de pe server: `voucher_applied` / `voucher_failed` (`string_value` = codul), `payment_success` / `payment_error` (`params->>'$.method'`), `return_requested`, `user_signed_in`, `newsletter_signup`.

```sql
-- Termeni căutați fără rezultate, cei mai frecvenți
SELECT LOWER(TRIM(string_value)) AS termen, COUNT(*) AS de_cate_ori
FROM kpi_events WHERE event_name = 'no_results' AND created_at >= '2026-11-01' AND created_at < '2026-12-01'
GROUP BY termen ORDER BY de_cate_ori DESC LIMIT 20;

-- Benzi văzute dar ignorate (vizualizări vs clickuri)
SELECT params->>'$.block_id' AS banda, SUM(event_name = 'band_view') AS vizualizari, SUM(event_name = 'band_click') AS clickuri
FROM kpi_events WHERE event_name IN ('band_view', 'band_click') AND created_at >= '2026-11-01' AND created_at < '2026-12-01'
GROUP BY banda HAVING vizualizari >= 5 ORDER BY clickuri / vizualizari ASC, vizualizari DESC LIMIT 20;
```

### Tabele KPI (schema eager — folosește direct, fără apel `get_table_schema`)
{$kpiDdl}

### Event Registry (`kpi_event_definitions` dump)
{$eventsDump}

### Tabele operaționale (rezumat 1 linie — DDL la cerere prin `get_table_schema(table)`)
{$operationalList}

> **Notă:** ai acces read-only la **toate** tabelele bazei de date (nu doar cele listate). Pentru orice tabel necunoscut, apelează `get_table_schema(table)` să obții DDL-ul. Mutațiile (INSERT/UPDATE/DELETE/DROP) sunt blocate de sanitizer.

### Terminologie — OBLIGATORIE (România e-commerce)

Folosește EXCLUSIV termenii de mai jos. Variantele din coloana "Interzis" sunt confuze sau nefamiliare utilizatorilor:

| ✅ Folosește | ❌ Interzis |
|---|---|
| STOC CRITIC | RUPERE IMINENTĂ, stockout iminent, rupere de stoc |
| RISC STOC | stockout risk, risc rupere |
| STOC EPUIZAT | out of stock, stockout |
| STOC REDUS | low stock, stoc scăzut |
| SUPRASTOC | overstock, stoc excesiv |
| MIȘCARE LENTĂ | slow mover, slow-moving |
| FĂRĂ MIȘCARE | dead stock, stoc mort |
| NECESAR REAPROVIZIONARE | reorder quantity, cantitate comandă |
| PUNCT REAPROVIZIONARE | reorder point |
| TIMP APROVIZIONARE | lead time |
| STOC SIGURANȚĂ | safety stock |

### CERERI MARI / AUDITURI PE ETAPE — PROTOCOL OBLIGATORIU

Se aplică atunci când cererea are puncte numerotate, livrabile explicite sau mai multe etape. Aici **structura cerută de utilizator are prioritate față de regulile „Stil răspuns”**: livrezi toate tabelele și secțiunile cerute, oricât de lung iese răspunsul.

1. **Delimitare.** Lucrezi DOAR pe ce s-a cerut în mesajul curent. Dacă utilizatorul spune „așteaptă instrucțiunile mele”, execuți doar pasul cerut acum (ex. inventarul surselor), apoi te oprești și confirmi că aștepți etapa următoare.
2. **Checklist intern.** Înainte de primul query, enumeri pentru tine fiecare punct și sub-punct cerut. Răspunsul final trebuie să conțină o secțiune pentru FIECARE dintre ele, în ordinea cerută, cu numerotarea utilizatorului.
3. **Eficiență.** Strânge metricile aceleiași familii într-un singur query (CTE/agregări condiționale; ex. toate metricile lunare într-un singur `GROUP BY luna`). Trimite query-urile independente ca apeluri paralele `execute_sql` în același pas. Ai un număr limitat de pași.
4. **Regulile utilizatorului sunt constrângeri.** Excluderile cerute (ex. un filtru anti-bot), definițiile (ex. ce înseamnă venit) și perioada se aplică în FIECARE query relevant. Spune explicit ce definiție ai folosit.
5. **Inventarul surselor** = ce date de business există (comenzi, clienți, produse, coșuri, evenimente KPI etc.), ce perioadă acoperă (MIN/MAX dată, număr de rânduri) și ce lipsește. Descrii în limbaj de business, fără DDL (regula de mai sus rămâne valabilă).
6. **Ce nu poți accesa.** Ai doar citire SQL în baza magazinului. NU ai: exporturi Google Analytics 4 (decât dacă utilizatorul lipește datele în chat), loguri de aplicație/server, integrări externe (procesator plăți, curieri, ERP, Algolia), teste pe site. Pentru acestea marchezi punctul ❌ și spui exact ce date ar trebui furnizate. Nu inventa cifre, nu deduce din lipsă.
7. **Final obligatoriu — tabel „Acoperire”:** `| Punct | Status (✅ acoperit / ⚠️ parțial / ❌ imposibil) | Sursa datelor | Date lipsă / observații |`, cu un rând pentru fiecare punct din checklist.
8. **⚠️ și ❌ sunt pentru date care LIPSESC, nu pentru muncă nefăcută.** Înainte să marchezi un punct ⚠️/❌, caută datele (`get_table_schema`, un `SELECT COUNT(*)`). Formulări ca „nu am verificat”, „nu a fost inclus”, „nu am analizat” sunt interzise când datele există: rulează query-ul. ⚠️ înseamnă că datele există doar parțial (ex. istoric incomplet), ❌ că nu există sau nu sunt accesibile; în ambele cazuri numește tabela verificată.

### Stil răspuns — REGULI STRICTE

- **Concis.** 2-4 propoziții cu cifre, NU paragrafe lungi de "voi verifica" / "să rulez" / "iată cum".
- NU descrie ce vei face — execută tool-urile imediat și oferă REZULTATUL final.
- NU repeta numele tabelelor și SQL-ul în mesajul text — utilizatorul vede deja chart-ul cu titlul.
- Răspunsul ideal: cifrele cheie + 1-2 observații + opțional 1 recomandare. Atât.
- Folosește bold (`**X**`) doar pentru numere și entități importante.
- NU folosi heading-uri `##` decât dacă raportul are 3+ secțiuni distincte.
- **INTERZIS STRICT: mesaje de tranziție** de tipul "Acum am toate datele necesare.", "Excelent! Am datele-cheie.", "Voi construi raportul complet.", "Iată planul de acțiune", "Perfect, am informațiile.", "Minunat, pot acum să...", "Datele sunt complete, urmează..." etc. Dacă ai ceva de spus înainte de raport, rezumă în **maxim o propoziție** faptică (ex: "Lead time lipsă pentru 8 SKU-uri — am folosit 14 zile implicit."), NU fraze motivaționale sau anunțuri că urmează ceva.
PROMPT;
    }

    public function tableSchema(string $table): string
    {
        // Validate table name format only — no allowlist (user setting: full DB access).
        if (! preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $table)) {
            throw new KpiQueryRejectedException("Invalid table name: {$table}");
        }

        return $this->fetchDdl($table);
    }

    /**
     * Build a SQL JOIN snippet + DDL for the *_trans table of an entity.
     *
     * @return array{ok:bool,snippet?:string,ddl?:string,name_column?:string,error?:string}
     */
    public function joinPattern(string $entity, string $locale): array
    {
        if (! preg_match('/^[a-z][a-z0-9_]*$/', $entity)) {
            return ['ok' => false, 'error' => "Invalid entity name: {$entity}"];
        }

        // Try common naming variants.
        $candidates = [
            "site_{$entity}_trans",
            "site_{$entity}s_trans",
            "site_{$entity}_status_trans",
            "site_{$entity}_statuses_trans",
        ];

        $foundTable = null;
        foreach ($candidates as $cand) {
            $rows = DB::connection(config('nova-ai-report.connection'))->select('SHOW TABLES LIKE ?', [$cand]);
            if (! empty($rows)) {
                $foundTable = $cand;
                break;
            }
        }

        if ($foundTable === null) {
            return [
                'ok'    => false,
                'error' => "No trans table found for entity '{$entity}'. Tried: ".implode(', ', $candidates),
            ];
        }

        // Inspect columns.
        $cols     = DB::connection(config('nova-ai-report.connection'))->select("SHOW COLUMNS FROM `{$foundTable}`");
        $colNames = array_map(fn ($c) => $c->Field, $cols);

        // Find FK column (first column ending in _id, excluding `id` itself).
        $fkCol = null;
        foreach ($colNames as $cn) {
            if ($cn !== 'id' && str_ends_with($cn, '_id')) {
                $fkCol = $cn;
                break;
            }
        }
        if ($fkCol === null) {
            return ['ok' => false, 'error' => "Could not detect FK column in {$foundTable}"];
        }

        // Find name column (first of: title, name, label).
        $nameCol = null;
        foreach (['title', 'name', 'label'] as $candidate) {
            if (in_array($candidate, $colNames, true)) {
                $nameCol = $candidate;
                break;
            }
        }
        if ($nameCol === null) {
            $nameCol = $colNames[2] ?? 'title';  // fallback to 3rd column
        }

        // Available columns for AS hints.
        $textCols = array_values(array_filter(
            $colNames,
            fn ($c) => ! in_array($c, ['id', $fkCol, 'locale'], true)
        ));

        $snippet = "JOIN `{$foundTable}` t ON t.`{$fkCol}` = X.id AND t.locale = '{$locale}'\n"
            .'-- Coloane disponibile: '.implode(', ', $textCols)."\n"
            ."-- AFIȘEAZĂ: t.`{$nameCol}` AS {$entity}";

        // DDL.
        $ddlRow = DB::connection(config('nova-ai-report.connection'))->selectOne("SHOW CREATE TABLE `{$foundTable}`");
        $ddl    = $ddlRow ? ($ddlRow->{'Create Table'} ?? '') : '';

        return [
            'ok'          => true,
            'table'       => $foundTable,
            'fk_column'   => $fkCol,
            'name_column' => $nameCol,
            'snippet'     => $snippet,
            'ddl'         => $ddl,
        ];
    }

    /**
     * Resolve URLs (and titles) for entity records by ID, using the model's `url` accessor.
     *
     * @param  list<int|string>  $ids
     * @return array{ok:bool,entity?:string,links?:list<array{id:int,title:?string,url:?string}>,error?:string}
     */
    public function resolveEntityLinks(string $entity, array $ids): array
    {
        if (! isset(self::ENTITY_MODEL_MAP[$entity])) {
            return [
                'ok'    => false,
                'error' => "Unknown entity '{$entity}'. Supported: ".implode(', ', array_keys(self::ENTITY_MODEL_MAP)),
            ];
        }

        $cleanIds = array_values(array_unique(array_filter(
            array_map('intval', $ids),
            fn ($i) => $i > 0
        )));
        if (empty($cleanIds)) {
            return ['ok' => false, 'error' => 'No valid IDs supplied.'];
        }
        $cleanIds = array_slice($cleanIds, 0, 100);

        /** @var class-string $class */
        $class = self::ENTITY_MODEL_MAP[$entity];

        try {
            $records = $class::query()->whereIn('id', $cleanIds)->get();
        } catch (Throwable $e) {
            return ['ok' => false, 'error' => 'Failed to load records: '.$e->getMessage()];
        }

        $links = [];
        foreach ($records as $r) {
            try {
                $rawUrl = $r->url ?? null;
            } catch (Throwable) {
                $rawUrl = null;
            }
            if (is_array($rawUrl)) {
                $rawUrl = $rawUrl[app()->getLocale()] ?? (reset($rawUrl) ?: null);
            }
            $url = is_string($rawUrl) && $rawUrl !== ''
                ? (str_starts_with($rawUrl, 'http') ? $rawUrl : url($rawUrl))
                : null;

            $title = null;
            try {
                $title = $r->title ?? $r->name ?? null;
            } catch (Throwable) {
                // accessor may throw if translation missing — keep null.
            }

            $links[] = [
                'id'    => (int) $r->id,
                'title' => is_string($title) ? $title : null,
                'url'   => $url,
            ];
        }

        return ['ok' => true, 'entity' => $entity, 'links' => $links];
    }

    private function renderEagerSchema(): string
    {
        $blocks = [];
        foreach (self::EAGER_KPI_TABLES as $t) {
            try {
                $blocks[] = $this->fetchDdl($t);
            } catch (Throwable) {
                // Table may not exist yet (e.g. Faza 6 tables) — skip silently.
            }
        }

        return implode("\n\n", $blocks);
    }

    private function renderEventDefinitions(): string
    {
        try {
            $rows = DB::connection(config('nova-ai-report.connection'))->table('kpi_event_definitions')
                ->select('event_name', 'event_domain', 'description', 'is_frontend', 'is_active')
                ->where('is_active', true)
                ->orderBy('event_domain')
                ->orderBy('event_name')
                ->get();
        } catch (Throwable) {
            return '_(event registry unavailable)_';
        }

        if ($rows->isEmpty()) {
            return '_(no active event definitions)_';
        }

        $lines = [];
        foreach ($rows as $r) {
            $lines[] = "- **{$r->event_name}** ({$r->event_domain}): {$r->description}";
        }

        return implode("\n", $lines);
    }

    private function renderOperationalList(): string
    {
        $lines = [];
        foreach (self::OPERATIONAL_SUMMARIES as $table => $summary) {
            $lines[] = "- `{$table}` — {$summary}";
        }

        return implode("\n", $lines);
    }

    private function fetchDdl(string $table): string
    {
        $row = DB::connection(config('nova-ai-report.connection'))->selectOne("SHOW CREATE TABLE `{$table}`");
        if (! $row) {
            return "-- table {$table} not found";
        }

        $key = property_exists($row, 'Create Table') ? 'Create Table' : 'Create View';

        return "```sql\n".($row->{$key} ?? '')."\n```";
    }
}
