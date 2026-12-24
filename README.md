# concept24/nova-ai-report

KPI Reports & BI Agent tool for Concept24 CMS — daily/weekly/monthly analytics dashboards and AI-powered chat for e-commerce, built on Laravel Nova.

---

## Requirements

- PHP 8.2+
- Laravel 11, 12 or 13
- Laravel Nova 4.12+ / 5.x
- OpenRouter API key

---

## Installation

```bash
composer require concept24/nova-ai-report
```

The service provider is auto-discovered. Migrations run automatically via `loadMigrationsFrom`. Publish config manually:

```bash
php artisan vendor:publish --tag=nova-ai-report-config
```

To copy migrations into your app's `database/migrations/` (optional):

```bash
php artisan vendor:publish --tag=nova-ai-report-migrations
```

To seed the default prompt library (30 standard e-commerce reports):

```bash
php artisan db:seed --class="Concept24\NovaAiReport\Database\Seeders\AiReportPromptSeeder"
```

---

## Configuration

`config/nova-ai-report.php` (takes full priority over package defaults):

| Key | Env var | Default |
|-----|---------|---------|
| `openrouter.api_key` | `OPENROUTER_API_KEY` | — |
| `default_model` | `NOVA_AI_REPORT_DEFAULT_MODEL` | `~anthropic/claude-opus-latest` |
| `models.primary` | `NOVA_AI_REPORT_MODEL_PRIMARY` | `~anthropic/claude-sonnet-latest` |
| `models.fast` | `NOVA_AI_REPORT_MODEL_FAST` | `google/gemini-3-flash-preview` |
| `models.reasoning` | `NOVA_AI_REPORT_MODEL_REASONING` | `~anthropic/claude-opus-latest` |
| `max_tool_iterations` | `NOVA_AI_REPORT_MAX_TOOL_ITERATIONS` | `60` |
| `max_tokens` | `NOVA_AI_REPORT_MAX_TOKENS` | `32000` |
| `reasoning_effort` | `NOVA_AI_REPORT_REASONING_EFFORT` | `medium` |
| `brief_reasoning_effort` | `NOVA_AI_REPORT_BRIEF_REASONING_EFFORT` | `high` (briefuri cu ≥3 puncte) |
| `brief_max_tokens` | `NOVA_AI_REPORT_BRIEF_MAX_TOKENS` | `64000` |
| `max_continuations` | `NOVA_AI_REPORT_MAX_CONTINUATIONS` | `3` (răspuns tăiat la `max_tokens` → continuare automată) |
| `stream_retries` / `stream_retry_delay` | `NOVA_AI_REPORT_STREAM_RETRIES` / `…_RETRY_DELAY` | `2` / `5` s (erorile 400–404/413 nu se reiau) |
| `max_run_seconds` | `NOVA_AI_REPORT_MAX_RUN_SECONDS` | `1800` (ridică limita Octane de 30 s pe stream) |
| `connection` | `NOVA_AI_REPORT_DB_CONNECTION` | conexiunea implicită (BI pe altă bază) |
| `cache_ttl` | `NOVA_AI_REPORT_CACHE_TTL` | `300` |
| `rate_limit` | `NOVA_AI_REPORT_RATE_LIMIT` | `30,1` |

Minimum `.env`:

```env
OPENROUTER_API_KEY=sk-or-...
```

---

## Database

### Tables

| Table | Purpose |
|-------|---------|
| `nova_ai_report_conversations` | BI Agent chat sessions (user_id, title, model, model_tier) |
| `nova_ai_report_messages` | Chat messages (role, content, tool_calls, query_results) |
| `nova_ai_report_logs` | Per-request usage tracking (tokens, cost, latency, tool_calls_count) |
| `nova_ai_report_prompts` | Global saved prompt library (title, content, sort_order) |

### Prompts table

```
nova_ai_report_prompts
  id            bigint PK
  title         varchar(255)
  content       text  (max 5000 chars)
  sort_order    int   (default 0)
  created_at    timestamp
  updated_at    timestamp
```

Prompts are **global** — no user ownership, no sharing flags. All Nova users share the same library.

### Seeder

`AiReportPromptSeeder` ships 30 standard e-commerce report prompts in Romanian, organized by category:

| Category | Prompts |
|----------|---------|
| Vânzări & Venituri | 6 — revenue, product/category sales, AOV, vouchers, returns, profitability |
| Comportament Utilizatori | 5 — conversion rate, funnel, cart abandonment, page performance, site search |
| Clienți & Loialitate | 7 — new vs. returning, CLV, cohort retention, repeat purchase, RFM, churn risk, reviews |
| Produse & Stoc | 6 — bestsellers/worst performers, critical stock, replenishment, dead stock, cross-sell, wishlist |
| Operațional & Logistică | 3 — order status, delivery performance, payment methods |
| Financiar & Strategic | 3 — executive dashboard, net profitability after returns, 6-month strategic trend |

Excludes: GA4, Google Ads, Meta/TikTok, Hotjar/Clarity — uses only internal database data.

---

## Features

### KPI Dashboards

The page has three views in a bar above the tabs: **Analytics** (the KPI tabs below; opens on Overview), **Roles** (the same figures and the gallery prompts grouped by the team roles: catalog, campaigns, conversion, customer consultant, retention, BI analyst; defined in `resources/js/utils/roles.js`, no new endpoint) and **Chat BI**. A prompt picked on a role page opens Chat BI with the question filled in, not sent. `?tab=<tab>` still opens a tab, `?tab=roles&role=<key>` a role.

Tab-based dashboards over the `kpi_*` tables of the host app's Kpi module. When the module is off or its tables are missing, the KPI tabs show an explanatory empty state instead of failing (`EnsureKpiAvailable` middleware answers `{"available": false}`); the BI Agent keeps working on the shop tables. UI translated in Romanian and English (`resources/lang/{ro,en}.json`, loaded with `Nova::translations`).

| Tab | Data source | What it shows |
|-----|-------------|---------------|
| Overview | daily rollups + `kpi_events` | KPI cards vs. previous period, sales channels (AI assistant, AI-referred traffic) |
| Realtime | `kpi_events`, `kpi_sessions` | last 30 minutes, auto-refresh every 30 s while the tab is open: active users now (5 min) / in 30 min, page views per minute, sources, devices, top events, pages being viewed (title, path, views, active now); no date picker |
| Sales | `kpi_daily_sales`, `site_orders`, `kpi_abandoned_carts` | revenue, orders, conversion %, cart abandonment % (from cart events); block „Abandoned and recovered carts” (abandoned count / value, recovered count / value, recovery rate overall and with / without the reminder email, vs. previous period, with a note that the reminder goes only to newsletter subscribers, so the two rows compare different groups and the gap is not the email's effect; hidden without the `kpi_abandoned_carts` table); *Carts that cannot get a reminder* (guests, count / value), *Time to recovery* (under 1 h, 1–24 h, 1–3 days, 3–30 days), *What the abandoned-cart automation brings* (test vs control recovery rate and per email sent → click → order, from `automation_enrolments` / `automation_messages`), and the cart list one by one (`GET sales/abandoned-carts`, filters all / account / guest / recovered / open, 50 per page, CSV export; customer name and email only for Super Admin) |
| Traffic | `kpi_daily_traffic`, `kpi_sessions` | sessions, sources and mediums; "Technology and language": sessions, orders, conversion and revenue by browser, OS, screen resolution (top 10), browser language and site language (from `kpi_sessions`, no location / IP) |
| Acquisition | `kpi_daily_traffic`, `kpi_sessions`, `kpi_events` | KPI cards vs. previous period (sessions, orders, conversion, revenue, revenue per session, new users, leads); channels (source / medium) and campaigns (`utm_campaign`) with sessions, orders, conversion and revenue (cost / ROAS / cost per order columns appear only when cost data exists); new users by the source of their first visit (needs `kpi_sessions.cookie_id`); leads (`sign_up`, `newsletter_signup`, `contact_form_submit`) by source with a daily trend |
| Pages | `kpi_daily_pages` (rollup), `kpi_events` for the drill-down | sortable, searchable, paginated table with each figure's share of the total; switch between *Viewed pages* (views, users, views per user, avg. engagement time, 75% scroll, clicks, key events) and *Landing pages* (entrances, bounce rate, key-event rate, orders, revenue); daily chart with a Total line plus the ticked rows (default top 5). Click a row for the page detail (raw `kpi_events` for that path): daily trend, scroll 25/50/75/100%, clicks by type, content bands (views, clicks, click rate, position), most clicked products, cart / order conversion of the sessions that saw the page. Users are distinct over the period, computed from `kpi_events` for the rows shown (so the user-based columns are not sortable); revenue is attributed to the session's landing page |
| Events | `kpi_daily_events` (rollup), `kpi_events` for distinct users and the detail | every event of the period: label, domain, count (share of total, change vs. previous period; `purchase` counts distinct orders, not order lines), sessions, distinct users (cached `cache_ttl`), per user; daily chart with the ticked rows (default top 5); click an event for its daily trend, page types, source / medium and top products. With a segment active everything is computed from `kpi_events` |
| Behaviour (UX) | `kpi_daily_ux`, `kpi_events` | scroll reach per page type (50/75/100%), repeated (rage) clicks, content bands most viewed / seen but ignored, filters used, pagination depth; *Navigation from the menu*: most used links of the main menu (label, path, clicks, visits), share of visits that use the menu, desktop vs mobile (`menu_click`; the platform stamps `data-kpi-menu` on the header links) |
| Products | `kpi_daily_products`, `site_products`, `kpi_events` | views, add-to-cart, purchases per product; *Click rate in lists*: per product how often it was seen in category / search / band lists (`view_item_list`), clicks, click rate and average position (rollup columns `list_impressions`, `list_clicks`, `avg_list_position`), top "seen a lot, clicked little", breakdown by type of list; the segment bar applies to this block only |
| Search | `kpi_events` | top terms with click-through rate, searches without results, daily trend; *Reworded searches* (computed, no new event): share of visits that searched a different term within 5 minutes, top "term → next term" pairs, and whether the rewording led to a result click |
| Retention | `site_orders`, `kpi_sessions` | customers from orders (new vs returning with revenue, repurchase rate, median days to the 2nd order, monthly cohorts with % who ordered again, cumulative lifetime value per customer, top customers by lifetime value — IDs only, no personal data); visitors from `kpi_sessions.cookie_id` (new vs returning per day, return after 1 / 7 / 30 days, weekly cohorts). The customers part works even with the Kpi module off |
| Funnels | `kpi_daily_funnels`, `kpi_events` | stylised SVG funnel (share of first step, step conversion, biggest drop); funnels incl. checkout steps and AI Assistant → Cart; block „Where customers get stuck” under the funnels: top `checkout_error` reasons (step + field + reason, attempts, visits affected — field names only, never typed values) |
| Interests | `kpi_daily_interests` (rollup written by the app's `kpi:aggregate-daily`), plus on-demand queries over `kpi_events` / `kpi_sessions` / `kpi_daily_products` / `kpi_daily_pages` / orders | „Interese” tab, top to bottom: **Pe scurt** (story figures: biggest jump, high interest / low conversion, unmet demand, sessions analysed vs the previous period; Atlas field or links to the prompt gallery when Atlas is off) · **Sfera + detaliul interesului** (rule-based interpretation sentence, chart following the chosen period — daily at 7 / 30 days, weekly at 90 — with last-year overlay once there are 12+ months of history, score / views / carts / wishlist / orders, funnel, top 5 products with stock and price, co-interests) · **De făcut acum** („Atlas a observat” with coloured tags, Atlas / CMS action and „Ascunde”; interests without stock; wanted-but-unbought products; list performance) · **Tendințe** (rising / falling incl. interests that dropped out of the top, new, extinct, seasonal streaks) · **Ce caută lumea** · **Interes față de vânzări** (matrix with the opportunity list, interest share vs revenue share, price bands) · **Cine și de unde** (traffic source / campaign with cost per interested session, new vs returning, mobile vs desktop, day × hour heatmap, counties by IP location + delivery counties, visitor language when more than one) · **Profilele clienților** (aggregate only, via the app's `CustomerProfileProvider`: customers per segment (orders) and stage, value per segment, main interests per segment, pick an interest to see how many customers have it and how many allow personal use; at-risk / lost value; every cell under the minimum (5) is hidden and counted as „N grupuri sub 5 clienți”; lazy) · **Drumuri și perechi** (category paths, bought after, bought together, started-and-unfinished carts, page signals) · **Toate interesele** (sortable / filterable table + CSV). 7 / 30 / 90 days and device (all / mobile / desktop / tablet) / new-returning segments; below `interests.min_sessions` an explanatory screen. The dashboard card (`Cards\InterestSphere`) is a compact variant (`?lite=1`) that shows the same figures as the tab on the „all” segment (same computation and cache key, so the high-interest / low-conversion count always agrees); a click on a node opens the tab at `?tab=interests&node=dimension:key`. Distinct visitors / sessions are counted per period, never summed across days or segments; everything is aggregated and anonymous |
| Recomandări | experiment from the app (`RecommendationInsightsProvider`, computed on demand, cached 15 min) + `kpi_daily_recommendations` (rollup) | verdict in plain Romanian on whether the new recommendations help: test vs control, per exposed visitor over 7 days after the first exposure, closed cohorts only; primary metrics add-to-cart rate and CTR with 95% intervals, secondary order rate and revenue per visitor (capped at p99); minimum detectable effect at the current volume; red alarm when the test/control split does not match the configured percentage (sample ratio mismatch); funnel per block / strategy / product source and a daily trend, with orders and revenue labelled „attributed, not incremental” |

**Segment bar** (under the date picker, shared by all tabs and kept when switching tabs): device, new / returning visitors, source / medium. On the tabs where the bar is active (Realtime, Acquisition, Pages, Behaviour, Search, Events, Retention) the segment applies to everything shown, computed from `kpi_events` / `kpi_sessions` instead of the daily rollups (cached per period + segment where heavy); what cannot be split (campaign costs, customers from orders) says so next to the block. Tabs built on rollups without these dimensions (Overview, Sales, Traffic, Funnels) do not show the bar at all; on Products the bar applies only to the *Click rate in lists* block (computed from `kpi_events` while a segment is active), the rest of the tab stays on all visitors and says so. Values are whitelisted (`Http/Support/Segment.php`) and bound as parameters.

**Internal traffic**: sessions / events of visitors seen signed in with a Nova-access user are flagged at ingest and left out of the aggregators and of every raw query (`Http/Support/KpiQuery.php`) while `kpi.exclude_internal` (`KPI_EXCLUDE_INTERNAL`, default true) is on.

**Recommendations tab contract**: the host app binds `Concept24\NovaAiReport\Contracts\RecommendationInsightsProvider` (`experiment()` returns the report, including `labels` = `{strategies, sources}` read from the server so new strategies and sources are named without a package release; `labels()` names the blocks); without a binding the tab shows only the rollup. Endpoint: `GET /nova-vendor/nova-ai-report/recommendations` (`date_from`, `date_to`; the experiment part ignores the dates, it always covers the current period). The BI chat sees `kpi_daily_recommendations` with the warning that its orders and revenue are attributed, not incremental.

### BI Agent Chat

AI-powered chat that queries operational and KPI tables via a tool-call loop.

- Multi-turn conversation with tool calls: `execute_sql`, `get_table_schema`, `get_join_pattern`, `get_entity_links`, `get_report_recipe`
- Multi-model picker: Gemini Flash/Pro, OpenAI (Astra, Sol, Terra, Mini), Claude (Sonnet, Opus, Fable), Grok, Kimi — OpenRouter „latest” aliases
- SSE real-time streaming with animated typing indicator
- Silent retry on failed tool calls
- Per-conversation cost display
- Conversation management: rename, delete, search, multi-tab
- **Report mode**: when the question asks for a report, an analysis or a decision, the answer is structured — summary with Δ% vs. the previous period, indicators table, what explains the change, anomalies, at most 3 recommendations tied to figures, data limits. Quick questions stay short
- **Analytical rigour** in the system prompt: source of truth per figure (orders/customers from the shop tables, traffic/behaviour from `kpi_*`), KPI coverage start, small samples, totals check, visitors without an identifier, test / internal orders (domains of admin accounts), ranking criterion, no unproven technical diagnoses; the KPI rollups (`kpi_daily_pages`, `kpi_daily_events`, `kpi_campaign_costs`) with usage rules and example SQL. Measured on 12 questions with a blind judge: 110 → 134 / 144
- **Safe Markdown** (`resources/js/utils/markdown.js`): raw HTML from model answers is escaped, links only `http(s)`, `mailto`, relative and anchors, images only same-site relative paths (no external image loads); `node resources/js/utils/markdown.test.mjs` runs the XSS payload checks

**Routing**: all BI Agent endpoints are prefixed `/nova-vendor/nova-ai-report/bi-agent/` and protected by Nova + `Authorize` middleware.

| Method | Path | Description |
|--------|------|-------------|
| `POST` | `chat` | Stream a response (SSE) |
| `GET` | `config` | Available models, defaults, KPI table presence |
| `GET` | `credits` | OpenRouter credit balance |
| `GET` | `usage` | Per-day usage stats |
| `GET/POST` | `conversations` | List / create |
| `GET/PATCH/DELETE` | `conversations/{id}` | Show / update / delete |
| `GET/POST` | `prompts` | List / create prompts |
| `PATCH/DELETE` | `prompts/{id}` | Update / delete prompt |
| `POST` | `export` | Generate HTML export |

### Saved Prompts

Global library of reusable prompt templates accessible from two entry points:

- **Prompts tab** — split-panel management UI (CRUD, search, inline edit)
- **⚡ button in ChatInput** — modal picker that inserts prompt content into the textarea

### Chat Export

Selective export of agent responses to a self-contained HTML file.

- Click the ↓ button in the tab bar to enter selection mode
- Checkboxes appear on each exportable message (text + charts/tables)
- Transitional inter-tool notes are excluded from export automatically
- Click **Export HTML** — `html2canvas` captures chart messages as PNG screenshots; text messages export as real HTML
- Downloads as `{conversation-title}.html`

---

## Architecture

### Backend

```
src/
  Http/
    Controllers/
      BiAgentController.php     — chat, config, credits, usage
      ConversationController.php — conversation CRUD
      PromptController.php       — prompt CRUD
      ExportController.php       — HTML export
      OverviewController.php / SalesController.php / TrafficController.php / UxController.php /
      ProductsController.php / SearchController.php / FunnelsController.php /
      RealtimeController.php / PagesController.php — KPI tab APIs (`/realtime`, `/pages`, `/pages/plot`, `/pages/detail?path=`)
      RetentionController.php    — `/retention/customers` (from orders, outside EnsureKpiAvailable) and `/retention/visitors` (from kpi_sessions, answers `{available:false}` itself)
      InterestsController.php    — `GET /kpi/interests?days=7|30|90&device=&visitor=&lite=` (`lite` = the tab's „all” segment) (inside EnsureKpiAvailable; re-checks the host's `App\Support\AiReportAccess` when present)
      InterestDetailsController.php — `GET /kpi/interests/detail?section=&days=&device=&visitor=&node=` (on-demand sections, whitelisted), `GET /kpi/interests/export` (streamed CSV of all interests), `POST /kpi/interests/dismiss` (hides an insight through the host's provider); same access re-check
    Middleware/
      EnsureKpiAvailable.php     — `{"available": false}` when the Kpi tables are missing
    Support/
      KpiTables.php              — Kpi module availability check (`interestsAvailable()` also needs `kpi_daily_interests`)
      InterestTrends.php         — the sphere's numbers: nodes, trends, links, rising / falling / faded, story, matrix, series, insights; cached `interests.cache_minutes`; `nodeDetail()` for the host's Atlas tool
      InterestDetails.php        — the on-demand sections (products behind an interest, stock, wanted products, searches, table, revenue share, sources / campaigns, audience, heatmap, paths, bought together, carts, price bands, counties, language, page signals); one cache entry per section, bounded results, parameterised SQL
  Contracts/
    InterestInsightsProvider.php — `forUser()` → the findings of the „Atlas a observat” strip; the host app binds its implementation (without one the sphere shows no findings)
  Cards/
    InterestSphere.php           — Nova card (`interest-sphere-card`) for the host app's dashboards
  Services/
    BiAgentOrchestrator.php      — tool-call loop
    ChatExportService.php        — HTML export generation
    KpiSchemaProvider.php        — system prompt + schema introspection
    KpiQuerySanitizer.php        — SQL safety (one SELECT/WITH statement, no executable comments / SLEEP / BENCHMARK / LOAD, sensitive column masking)
    NovaReportRecipes.php        — CMS report SQL recipes
    OpenRouterClient.php         — SSE streaming client
  Models/
    Conversation.php
    Message.php
    AiReportLog.php
    Prompt.php
```

### Frontend (Vue 3 Composition API)

```
resources/js/
  pages/
    AiReport.vue                  — root page, tab routing
  components/
    tabs/
      BiAgentTab.vue              — chat UI, export orchestration
      PromptsTab.vue              — prompt management (split panel)
      UsageTab.vue
      OverviewTab.vue / SalesTab.vue / TrafficTab.vue / UxTab.vue / ProductsTab.vue / SearchTab.vue / FunnelsTab.vue / RealtimeTab.vue / PagesTab.vue / RetentionTab.vue
    KpiFunnelChart.vue            — SVG funnel
    KpiUnavailable.vue            — empty state when the Kpi module is off
    DataTable.vue                 — simple table for the behaviour / search blocks
  utils/
    i18n.js                       — t() over Nova translations
    bi-agent/
      ChatThread.vue              — message list
      BiAgentMessage.vue          — single message (text / chart / export checkbox)
      BiAgentResultChart.vue      — chart/table renderer (Chart.js)
      ChatInput.vue               — textarea + model picker + ⚡ prompts button
      ExportBar.vue               — export mode action bar
      PromptPickerModal.vue       — modal prompt selector
```

### CSS

All component styles in `resources/css/tool.css` using `--ai-*` CSS variables scoped to `.nova-ai-report-wrap`. Dark mode via `.dark .nova-ai-report-wrap`.

---

## Changelog

| Version | Date | Notes |
|---------|------|-------|
| 2.0.14 | 2026-12-24 | **Fila Evenimente numără comenzile și arată ora calculului**: `purchase` are un rând pe fiecare linie a comenzii, deci lista, graficul și detaliul numără comenzile distincte (`order_id`), nu liniile; când perioada include ziua curentă, fila spune la ce oră s-au calculat totalurile de azi (`calculated_at`). `kpi_daily_events` se corectează la următoarea agregare a zilei, făcută de aplicația gazdă. Fără migrări |
| 2.0.13 | 2026-12-16 | **Fără raportul „Interacțiuni produse”**: platforma nu mai păstrează `site_products_history`; vizualizările, favoritele, adăugările în coș și comenzile vin din evenimentele KPI (`kpi_events`, `kpi_daily_products`). Rețeta `product_history` iese din Chat BI, iar favoritele din rețeta „Raport Produse” se numără pe produs, din `kpi_daily_products`. Fără migrări |
| 2.0.12 | 2026-12-13 | **Benzile din pagină descrise ca în Analytics**: tabelul „Benzile de conținut din pagină” (detaliul unei pagini și cardul din Roluri › Manager catalog) arată, ca tabelul „Cele mai afișate benzi de conținut”, unde e pusă banda (link spre pagina din CMS), titlul benzii și #id-ul, iar la layout numele lui cu codul dedesubt. Descrierea benzii stă într-un singur loc (`BandDetails`), folosit de ambele tabele. Fără migrări |
| 2.0.11 | 2026-12-12 | **Perioada de sus peste tot, pâlniile pe grupe, Roluri cu cardurile filelor**: sfera interesului din fila „Interese” și din Roluri folosește perioada aleasă sus (`date_from`/`date_to` pe `kpi/interests`, `…/detail`, `…/export`; selectorul stă în antetul sferei, fără comparație personalizată, iar perioada poate cuprinde ziua de azi); cardul de pe tablou păstrează 7 / 30 / 90 de zile încheiate. Fila „Pâlnii” are pâlniile pe grupe, pe drumul clientului (drumul spre comandă, căile spre produs, contul, finalizarea comenzii) și pâlnia nouă „Finalizare comandă, pas cu pas” (secțiunile paginii de detalii a comenzii). În Roluri, sub întrebările cu o filă din Analytics apar chiar cardurile acelei file, pe aceeași perioadă, iar butoanele „Întreabă în Chat BI” / „Întreabă Atlas” sunt iconițe cu explicație. Spațieri mai aerisite între carduri. Fără migrări |
| 2.0.10 | 2026-12-12 | **Roluri pe file**: rolurile sunt file ca în Analytics (Manager de Catalog implicit; pagina cu cele 6 carduri și „← Toate rolurile” au dispărut), antetul filei arată ce face rolul (titlu, descriere) și „Răspunde de”. Întrebările de la finalul fiecărei responsabilități au „Întreabă în Chat BI” (promptul din galerie sau textul întrebării) și „Întreabă Atlas” (textul întrebării, prin `window.C24VoiceAssistant.ask`, doar când asistentul CMS poate răspunde); rândurile cu filă păstrează „Vezi în Analytics › filă”. Fără migrări |
| 2.0.9 | 2026-12-12 | **Nume în loc de chei**: în Comportament, benzile de conținut arată unde sunt puse (resursa CMS + titlul ei, cu link), titlul benzii și numele layoutului peste cheia lui (`owner`, `owner_url`, `title`, `layout_name` pe rândurile `bands_top` / `bands_ignored`); filtrele `attr_{id}` / `filters.{slug}` arată numele atributului și id-ul (`attribute`), celelalte o etichetă (Brand, În stoc, Preț, În promoție, Noutăți). În Retenție, topul clienților are nume, email și id, cu link spre fișa clientului sau, la oaspeți, spre prima comandă (`customer`, doar pentru Super Admin; ceilalți văd id-ul). Celulele pe mai multe rânduri: `.nar-stack`. Fără migrări |
| 2.0.8 | 2026-12-11 | **Vânzări › coșuri abandonate**: comparația „cu / fără mail de reamintire” are trei rânduri care adunate dau totalurile din carduri: au primit mailul, cu cont fără mail, fără cont (`no_account` în `abandoned_carts.current/previous`); înainte un coș recuperat al unui vizitator apărea în card, dar în niciun rând. Cardul „Coșuri fără cont” numără doar vizitatorii care n-au primit reamintire (`without_account` = același grup). Variația sub 0,05% („0,0%”) apare gri, fără săgeată, nu ca o creștere (`KpiCard`). Fără migrări |
| 2.0.7 | 2026-12-11 | **Trei vederi**: bara de sus are Analytics (filele KPI, deschisă implicit pe Prezentare), **Roluri** și Chat BI; `?tab=<filă>` merge în continuare, `?tab=roles&role=<cod>` deschide un rol. **Roluri**: 6 roluri ale echipei (catalog, campanii, conversie, consultant clienți, retenție, analist BI) cu indicatorul principal, responsabilitățile cu cifrele lor față de perioada anterioară, trimiteri spre filele Analytics și rapoartele din galerie pe categoria rolului (`resources/js/utils/roles.js`, `RolesTab.vue`, fără endpoint nou); un raport ales deschide Chat BI cu întrebarea completată, netrimisă (`utils/chatBridge.js`, `ChatInput` prop `initialText`). **Vânzări › coșuri abandonate**: coșurile fără cont (număr, valoare), timpul până la recuperare, efectul automatizării „Coș abandonat” (test față de control, pe fiecare mail trimise → click → comandă, cu mediile din industrie), lista coșurilor unul câte unul cu filtre și export CSV (`AbandonedCartsController`, `GET sales/abandoned-carts` + `/export`; numele clientului doar pentru Super Admin). **Produse**: favoritele din interval, alertele de stoc care așteaptă, stocul pe produs, clasamentele cu același tabel ca restul filei și export CSV (înlocuiesc „Raport produse” din CMS); „afișări” și „clickuri” în loc de „văzute” și „apăsate”. Fără migrări |
| 2.0.6 | 2026-12-05 | **Vânzări › Coșuri abandonate**: notă sub comparația „cu / fără mail de reamintire” — mailul pleacă acum doar abonaților la newsletter, deci rândurile compară grupuri diferite și diferența nu arată efectul mailului; același lucru în descrierea `kpi_abandoned_carts` pentru Analistul BI (`KpiSchemaProvider`). Fără migrări |
| 2.0.5.1 | 2026-12-01 | Aceeași versiune ca 2.0.5, republicată ca Packagist să preia lansarea (fără schimbări de cod) |
| 2.0.5 | 2026-12-01 | **Recomandări (R1)**: fila nouă „Recomandări” în Analistul BI (`RecommendationsController`, `GET recommendations`, `RecommendationsTab.vue`, `KpiTables::RECOMMENDATIONS`, descriere + EAGER în `KpiSchemaProvider`): verdictul test față de control, cea mai mică diferență detectabilă, alarma de alocare și pâlnia pe bloc / strategie / sursă; contractul `RecommendationInsightsProvider` (aplicația îl leagă); `kpi_daily_recommendations` intră în schema analistului. Fila „Recomandări” citește etichetele strategiilor și ale surselor din `experiment.labels` (le trimite aplicația, din `Strategy::label()` / `RelationSource::label()`), cu dicționarul local ca rezervă: o sursă nouă apare cu numele ei fără o nouă versiune a pachetului. Fără migrări în pachet. **Fix**: cardul „Sfera interesului” de pe tablou nu mai folosește o variantă ușoară (sesiuni/comenzi din rollup-ul zilnic de vânzări, alt prag de conversie) — citește aceeași socoteală ca fila „Interese”, deci „interes mare, conversie mică” dă același număr. Eticheta evenimentului de server `rec_served` (R3: recomandările personale servite unui client cu acord) |
| 2.0.4 | 2026-11-29 | **Profilul clientului (4a)**: cardul „Profilul clientului” pe fișa clientului din CMS (`Cards\CustomerProfile`, `customer-profile-card`: mini-sferă și interese „Grup: valoare”, etapă, segment cu R/F/M doar la clienții cu comenzi, comenzi, activitate, dispozitiv / sursă / județ / palier, „Folosire personală: permisă / nepermisă — fără acord”, starea refuzului de statistică, comutatorul de opoziție cu confirmare în pagină); secțiunea agregată „Profilele clienților” în fila Interese (prag minim 5); rutele `customer-profile/{id}`, `customer-profile/{id}/opt-out`, `customer-profiles/aggregate` (Super Admin sau `ai-report:access` + dreptul de a vedea clientul); contractul `CustomerProfileProvider`; analistul BI nu poate interoga `visitor_identities`, `customer_profiles`, `customer_interests`. Comutatorul de opoziție cere dreptul `update` pe client și se înregistrează în jurnalul de activitate (cine, când, valoarea). Fără profil, cardul are butonul „Generează profilul acum” (`POST customer-profile/{id}/build`, aceeași autorizare ca opoziția, throttle; `CustomerProfileProvider::build()`, cheia `build_state` în profil) sau motivul (personal, opoziție). **Pâlnii**: setul de opt pâlnii în ordinea aprobată (Vizită → Comandă, Coș → Comandă, Fișa de produs → Comandă, Căutare → Comandă, Categorie → Coș, Benzi de conținut → Coș, Cont nou, Asistent AI → Comandă); ordinea vine din configul nou `funnels.order` (cele necunoscute la urmă, alfabetic), etichete RO/EN pentru pâlniile și pașii noi; pâlniile `search_to_cart` / `assistant_to_cart` dispar (aplicația golește rândurile vechi și recalculează). **Sfera interesului**: fila nouă „Interese” (sfera cu categorii, branduri și atribute după interes și trend, legături între teme, ce crește / scade, căutări fără rezultat, constatări „Atlas a observat”; perioadă 7 / 30 / 90 de zile, segment dispozitiv / vizitator, ecran explicativ sub pragul de sesiuni) și cardul Nova `Cards\InterestSphere` (componenta `interest-sphere-card`) pentru tablourile aplicației. Endpoint `GET kpi/interests` (`InterestsController`, în grupul `EnsureKpiAvailable`, accesul se reverifică prin `App\Support\AiReportAccess` al aplicației, când există) și `Support\InterestTrends`. Contractul `Contracts\InterestInsightsProvider`: constatările vin din aplicație. `kpi_daily_interests` (scris de `kpi:aggregate-daily` din aplicație) intră în `query_safety.allowed_tables` și în `KpiSchemaProvider`, ca analistul BI să-l poată interoga; config nou `interests` (`min_sessions`, `cache_minutes`). Scriptul și stilul pachetului se înregistrează și din `Nova::serving()` (`NovaAiReport::registerAssets()`), nu doar când unealta e vizibilă, ca un card să aibă componenta și pentru cine n-are meniul AI Report; `?tab=<fila>` deschide direct o filă. Fără migrări în pachet. **Email la prompturile programate**: coloanele `alert_email` / `alert_recipients` (migrarea `2026_11_29_150000`), validare în `PromptController` (adrese `email:rfc`, normalizate, cel mult 10, obligatorii când e bifat), în galerie bifa „Trimite pe email”, câmpul „Destinatari” și nota despre datele de client; trimiterea o face aplicația (`RunPromptAlert`) |
| 2.0.3 | 2026-11-29 | **Sfera interesului** — fila „Interese” (9 secțiuni: pe scurt, sfera cu detaliul interesului, de făcut acum, tendințe, ce caută lumea, interes față de vânzări, cine și de unde, drumuri și perechi, toate interesele + CSV) și cardul compact de pe tabloul principal; `InterestTrends` (zile încheiate, vizitatori și sesiuni distincte pe perioadă, creștere doar cu bază de cel puțin 1%, interese stinse), `InterestDetails` (secțiuni la cerere, cache până la sfârșitul zilei cu lacăt, 15 minute pentru cele cu stoc), legături calculate într-o singură trecere (30 de zile: sub 1 s în loc de peste 200 s); acces Super Admin sau `ai-report:access`; ascunderea constatărilor (`InterestInsightsProvider::dismiss`). **Pâlnii**: setul complet de 8, în ordinea din `funnels.order`, etichete în română. **Analist BI**: filele KPI aliniate vizual, doar cu fonturile CMS-ului. **Prompturi programate**: trimitere pe email (`alert_email`, `alert_recipients`). Scriptul pachetului se înregistrează o singură dată |
| 2.0.2 | 2026-11-27 | Intervalul orar și ora rulării **din 30 în 30 de minute** (`alert_from` / `alert_to` = minutul din zi, migrarea `2026_11_27_126000` înmulțește orele vechi cu 60; validare `multiple_of:30`). Frecvența **Lunar** (pe 1 ale lunii, la ora aleasă; `Prompt::MONTHLY` = 43200 minute). Scriptul și stilul se înregistrează cu amprenta conținutului în nume (`nova-ai-report-{md5}`): Nova le servește fără versiune, doar cu Last-Modified, iar browserul putea folosi ore întregi scriptul vechi după o actualizare (la 2.0.1 arăta „La fiecare 5 ore” și de mai multe ori „Săptămânal”) |
| 2.0.1 | 2026-11-27 | Programul prompturilor în **minute** (`alert_interval_minutes`, migrarea `2026_11_27_125000` mută valorile din `alert_interval_hours` × 60 și scoate coloana veche): frecvențe de la **5 minute** și 30 de minute, apoi 1, 2, 3, 6, 12 ore, zilnic, săptămânal (`Prompt::ALERT_INTERVALS` în minute); galeria arată „La fiecare 5 minute” / „La fiecare :n ore” |
| 2.0.0 | 2026-11-27 | **Prompturi programate**: în galerie, „Rulează programat” cu tipul **Alertă** (doar când condiția e îndeplinită) sau **Raport** (livrat la fiecare rulare), frecvență de la o oră la săptămânal, interval orar opțional, costul estimat pe lună și ultima rulare cu rezultatul; migrări `2026_11_27_100000` (`alert_*`) și `120000` (`alert_mode`); `Prompt::nextAlertRun()`, `alertRunsPerMonth()`, `ALERT_INTERVALS`, `ALERT_MODES`; rularea propriu-zisă o face aplicația gazdă. Galeria: grupuri de categorii pliabile, programul afișat pe fiecare prompt, filtrul „Programate”. Tabul „BI Agent” se numește „Chat BI”. `index` întoarce și `avg_run_cost`, `alert_options` |
| 1.8.2 | 2026-11-26 | Galeria de prompturi: **categorie** (text liber cu sugestii, filtru, listă grupată, căutare fără diacritice) și **prompturi private** (Vizibilitate: „Partajat cu echipa” / „Privat (doar eu)”; grupul „Private” e primul; un prompt privat îl vede și îl editează doar autorul, API-ul răspunde 404 altcuiva; `personal: true/false` la salvare). Migrare `2026_11_26_100000` (`category`, `user_id` cu FK `users`; categoria prompturilor existente din prefixul titlului „Categorie: …”); `Prompt::visibleTo($userId)`; seeder-ul pune categoria din prefix. Selectorul de prompturi din chat arată categoria |
| 1.8.1 | 2026-11-26 | Titlul uneltei („AI Report”) trece prin traduceri (`__('AI Report')`, cheie nouă în `resources/lang/{en,ro}.json`): aplicația gazdă îl poate redenumi cu `Nova::translations(['AI Report' => …])` în propriul `serving`. Fără migrări |
| 1.8.0 | 2026-11-11 | **Securitate** (validatorul SQL al BI Agent): o singură instrucțiune pe interogare — refuzată orice a doua instrucțiune după `;` (ex. `SELECT 1; SET …`, `SELECT 1; DO SLEEP(10)`), refuzate comentariile executabile MySQL `/*! … */`, `SLEEP()`, `BENCHMARK()`, `LOAD DATA` / `LOAD XML`; comentariile obișnuite nu mai declanșează refuzuri false. Rapoarte noi: „Coșuri abandonate și recuperate” în Vânzări, „Navigarea din meniu” în Comportament, „Rata de click în liste” în Produse, căutări reformulate în Căutare, „Unde se blochează clienții” sub Pâlnii |
| 1.7.0 | 2026-11-06 | Rapoarte în stilul GA: tab-uri noi „Timp real”, „Achiziție” (canale, campanii cu cost / ROAS / cost per comandă, utilizatori noi pe prima sursă, lead-uri), „Pagini” (vizualizate / de intrare, grafic cu rânduri bifate, detaliu cu benzi, derulare, clickuri, conversie), „Evenimente”, „Retenție” (clienți din comenzi: cohorte, valoare pe viață; vizitatori: revenire z1/z7/z30), „Tehnologie și limbă” în Trafic; bara de segmente (dispozitiv, noi / reveniți, sursă / mediu) pe tab-urile unde se aplică; trafic intern exclus; titluri de secțiune cu notă (SectionHeading), panouri cu plăci, pâlnii compacte; BI Agent: mod raport + rigoare analitică (evaluare oarbă 110 → 134 / 144) și Markdown sigur (fără HTML brut, fără imagini externe) |
| 1.6.0 | 2026-11-06 | KPI v2: tab nou „Căutare” (termeni de top cu rata de click, căutări fără rezultate); „UX” → „Comportament” (derulare pe tip de pagină, clickuri repetate, benzi de conținut văzute/ignorate, filtre, paginare); pâlnie SVG stilizată + pâlnia Asistent AI → Coș; canalele de vânzare în Prezentare și în BI Agent (asistentul AI, trafic din asistenți AI); conversie și abandon coș ca procente; ecran explicativ când modulul Kpi lipsește; interfață tradusă RO/EN; comparație cu perioada anterioară pe carduri |
| 1.5.1 | 2026-10-19 | Compatibilitate Laravel 11, 12 și 13 (`laravel/framework ^11.0\|^12.0\|^13.0`); PHP minim 8.2 |
| 1.5.0 | 2026-10-15 | Briefuri mari în etape: protocol de acoperire (tabel „Acoperire”), reasoning effort high + 64K pentru briefuri, continuare automată la `max_tokens`, o trecere de completare pentru punctele neverificate, sinteză la epuizarea pașilor, retry la erori de rețea, heartbeat SSE la 10 s, `max_run_seconds`; fix pierdere text lângă emoji (✅) și tokeni „0”; conexiune BI configurabilă; model implicit Opus latest |
| 1.4.13 | 2026-10-13 | Kimi (latest) grupat sub furnizorul Moonshot, alături de Kimi K2 |
| 1.4.12 | 2026-10-13 | Modele: aliasuri „latest” Gemini Flash, Gemini Pro și Kimi (Moonshot AI) |
| 1.4.11 | 2026-10-13 | Modele: aliasuri OpenRouter „latest” pentru OpenAI (Astra, Sol, Terra, Mini), Anthropic (Sonnet, Opus, Fable) și xAI (Grok); implicit Sonnet/Opus latest |
| 1.4.10 | 2026-10-12 | **Security**: the tool page (`/nova-ai-report`) rendered without login (`Nova::router()` applied only `nova.middleware`) and the API relied only on the tool's `canSee` (a guest crashed it with a 500 instead of a 401). Page now on `nova` + Nova `Authenticate` + `viewNova` + the tool's `Authorize`; API on `nova:api` + `Authorize`. Guests get a redirect to the Nova login / 401, Nova users failing `canSee` get 403 |
| 1.4.8 | 2026-05-19 | Fix UX/Traffic/Products tab KPI cards reading wrong API key (`current` → `kpis.*.current`); fix product name resolution (use `title` accessor instead of `name`); add `utils/labels.js` with human-readable labels for events/funnels/steps/page types; funnel chart improvements (wider labels, more spacing, value pill visible on both filled and empty bars) |
| 1.3.1 | 2026-05-02 | Fix o3/o1 temperature error (reasoning models skip temperature, use max_completion_tokens); increase max_tokens 4096→16384; compress large tool results in conversation history (first 60 rows); error/timeout messages survive loadTabMessages reload |
| 1.3.0 | 2026-04-30 | Migrations bundled in package; AiReportPromptSeeder (30 e-commerce reports); KPI tabs auto-hidden; Romanian terminology; operational tables priority; table overflow fix |
| 1.2.0 | 2026-04-30 | Chat export to HTML (html2canvas); nudge/retry chips; transitional message styling |
| 1.1.0 | 2026-04-29 | Saved Prompts (global library + modal picker + management tab) |
| 1.0.0 | 2026-04-29 | Initial release — BI Agent chat, KPI dashboards, model picker, usage tracking |
