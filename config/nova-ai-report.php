<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Cache TTL (seconds)
    |--------------------------------------------------------------------------
    */
    'cache_ttl' => env('NOVA_AI_REPORT_CACHE_TTL', 300),

    /*
    |--------------------------------------------------------------------------
    | Funnels tab: display order
    |--------------------------------------------------------------------------
    | Funnel keys in the order the "Funnels" tab shows them: the customer's road,
    | from any visit to the order. The tab groups them (FunnelsTab.vue): the road
    | to an order, how customers reach products, account, checkout. Funnels not
    | listed come last, alphabetically. Rows of funnels no longer defined by the
    | app (and not listed here) are still returned if they have data in the period.
    */
    'funnels' => [
        'order' => [
            'visit_to_purchase', 'product_to_purchase',
            'category_to_cart', 'search_to_purchase', 'band_to_cart', 'assistant_to_purchase',
            'signup',
            'checkout', 'checkout_steps',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Default Compare Mode
    |--------------------------------------------------------------------------
    | Supported: "previous_period", "previous_year"
    */
    'default_compare_mode' => env('NOVA_AI_REPORT_COMPARE_MODE', 'previous_period'),

    /*
    |--------------------------------------------------------------------------
    | OpenRouter API
    |--------------------------------------------------------------------------
    */
    'openrouter' => [
        'api_key'  => env('OPENROUTER_API_KEY'),
        'base_url' => 'https://openrouter.ai/api/v1',
    ],

    /*
    |--------------------------------------------------------------------------
    | LLM Models (3 tiers)
    |--------------------------------------------------------------------------
    */
    'models' => [
        'primary'   => env('NOVA_AI_REPORT_MODEL_PRIMARY', '~anthropic/claude-sonnet-latest'),
        'fast'      => env('NOVA_AI_REPORT_MODEL_FAST', 'google/gemini-3-flash-preview'),
        'reasoning' => env('NOVA_AI_REPORT_MODEL_REASONING', '~anthropic/claude-opus-latest'),
    ],

    'default_tier' => env('NOVA_AI_REPORT_DEFAULT_TIER', 'fast'),

    /*
    |--------------------------------------------------------------------------
    | Available Models (full picker list)
    |--------------------------------------------------------------------------
    | Source of truth for the UI dropdown. Each entry maps to an OpenRouter
    | model id and a legacy tier (used for timeout lookup).
    */
    /*
    | tier    → internal timeout bucket (primary | fast | reasoning).
    | speed   → friendly UI category (fast | balanced | reasoning).
    | price_in / price_out → USD per 1M tokens (OpenRouter list price; UI display only).
    */
    'available_models' => [
        // ── Fast ──────────────────────────────────────────────────────────────
        ['id' => '~openai/gpt-mini-latest', 'label' => 'GPT Mini (latest)', 'vendor' => 'OpenAI', 'tier' => 'fast', 'speed' => 'fast', 'price_in' => 0.75, 'price_out' => 4.50],
        ['id' => '~google/gemini-flash-latest', 'label' => 'Gemini Flash (latest)', 'vendor' => 'Google', 'tier' => 'fast', 'speed' => 'fast', 'price_in' => 0.75, 'price_out' => 3.75],
        ['id' => 'google/gemini-3-flash-preview',  'label' => 'Gemini 3 Flash',    'vendor' => 'Google',    'tier' => 'fast',      'speed' => 'fast',      'price_in' => 0.30,  'price_out' => 2.50],
        ['id' => 'google/gemma-4-31b-it',          'label' => 'Gemma 4 31B',       'vendor' => 'Google',    'tier' => 'primary',   'speed' => 'balanced',  'price_in' => 0.13,  'price_out' => 0.38],
        // ── Balanced ──────────────────────────────────────────────────────────
        ['id' => '~anthropic/claude-sonnet-latest', 'label' => 'Claude Sonnet (latest)', 'vendor' => 'Anthropic', 'tier' => 'primary', 'speed' => 'balanced', 'price_in' => 2.00, 'price_out' => 10.00],
        ['id' => '~openai/gpt-sol-latest', 'label' => 'GPT Sol (latest)', 'vendor' => 'OpenAI', 'tier' => 'primary', 'speed' => 'balanced', 'price_in' => 2.00, 'price_out' => 10.00],
        ['id' => '~openai/gpt-terra-latest', 'label' => 'GPT Terra (latest)', 'vendor' => 'OpenAI', 'tier' => 'primary', 'speed' => 'balanced', 'price_in' => 2.00, 'price_out' => 12.00],
        ['id' => '~x-ai/grok-latest', 'label' => 'Grok (latest)', 'vendor' => 'xAI', 'tier' => 'primary', 'speed' => 'balanced', 'price_in' => 2.00, 'price_out' => 6.00],
        ['id' => '~moonshotai/kimi-latest', 'label' => 'Kimi (latest)', 'vendor' => 'Moonshot',  'tier' => 'primary', 'speed' => 'balanced', 'price_in' => 0.73, 'price_out' => 13.50],
        ['id' => 'moonshotai/kimi-k2',             'label' => 'Kimi K2',           'vendor' => 'Moonshot',  'tier' => 'primary',   'speed' => 'balanced',  'price_in' => 0.57,  'price_out' => 2.30],
        // ── Reasoning ─────────────────────────────────────────────────────────
        ['id' => '~anthropic/claude-opus-latest', 'label' => 'Claude Opus (latest)', 'vendor' => 'Anthropic', 'tier' => 'reasoning', 'speed' => 'reasoning', 'price_in' => 4.00, 'price_out' => 20.00],
        ['id' => '~anthropic/claude-fable-latest', 'label' => 'Claude Fable (latest)', 'vendor' => 'Anthropic', 'tier' => 'reasoning', 'speed' => 'reasoning', 'price_in' => 10.00, 'price_out' => 50.00],
        ['id' => '~openai/gpt-astra-latest', 'label' => 'GPT Astra (latest)', 'vendor' => 'OpenAI', 'tier' => 'reasoning', 'speed' => 'reasoning', 'price_in' => 10.00, 'price_out' => 50.00],
        ['id' => '~google/gemini-pro-latest', 'label' => 'Gemini Pro (latest)', 'vendor' => 'Google', 'tier' => 'reasoning', 'speed' => 'reasoning', 'price_in' => 2.00, 'price_out' => 12.00],
        ['id' => 'google/gemini-3.1-pro-preview',  'label' => 'Gemini 3.1 Pro',    'vendor' => 'Google',    'tier' => 'reasoning', 'speed' => 'reasoning', 'price_in' => 2.00,  'price_out' => 12.00],
    ],

    'default_model' => env('NOVA_AI_REPORT_DEFAULT_MODEL', '~anthropic/claude-opus-latest'),

    'timeouts' => [
        'primary'   => env('NOVA_AI_REPORT_TIMEOUT_PRIMARY', 120),
        'fast'      => env('NOVA_AI_REPORT_TIMEOUT_FAST', 120),
        'reasoning' => env('NOVA_AI_REPORT_TIMEOUT_REASONING', 120),
    ],

    'temperature' => env('NOVA_AI_REPORT_TEMPERATURE', 0.1),
    'max_tokens'  => env('NOVA_AI_REPORT_MAX_TOKENS', 32000),

    // Reasoning depth per model call (low|medium|high; empty = provider default). Hidden
    // reasoning counts against max_tokens, so high effort needs a larger max_tokens.
    'reasoning_effort' => env('NOVA_AI_REPORT_REASONING_EFFORT', 'medium'),

    // Multi-point briefs (3+ numbered points, e.g. staged audits) get deeper reasoning
    // and a larger output budget than quick questions.
    'brief_reasoning_effort' => env('NOVA_AI_REPORT_BRIEF_REASONING_EFFORT', 'high'),
    'brief_max_tokens'       => env('NOVA_AI_REPORT_BRIEF_MAX_TOKENS', 64000),

    // Auto-continue when a reply is cut at max_tokens (finish_reason=length).
    'max_continuations' => env('NOVA_AI_REPORT_MAX_CONTINUATIONS', 3),

    // Retries for a model call that fails before streaming any text (network drop, 5xx).
    'stream_retries'     => env('NOVA_AI_REPORT_STREAM_RETRIES', 2),
    'stream_retry_delay' => env('NOVA_AI_REPORT_STREAM_RETRY_DELAY', 5),

    // Wall-clock cap for one agent run; overrides Octane's per-request max_execution_time.
    'max_run_seconds' => env('NOVA_AI_REPORT_MAX_RUN_SECONDS', 1800),

    /*
    |--------------------------------------------------------------------------
    | BI Agent — tool-call loop safety cap
    |--------------------------------------------------------------------------
    */
    'max_tool_iterations' => env('NOVA_AI_REPORT_MAX_TOOL_ITERATIONS', 60),

    /*
    |--------------------------------------------------------------------------
    | Database connection for the agent's queries
    |--------------------------------------------------------------------------
    | Name of a connection from config/database.php (e.g. a read replica or a
    | read-only MySQL user). Null = the app's default connection. Conversations
    | and logs always stay on the default connection.
    */
    'connection' => env('NOVA_AI_REPORT_DB_CONNECTION'),

    /*
    |--------------------------------------------------------------------------
    | SQL Query Safety
    |--------------------------------------------------------------------------
    */
    'query_safety' => [
        'timeout_seconds'  => 30,
        'max_rows'         => 10000,
        'allowed_prefixes' => ['SELECT', 'WITH'],
        'allowed_tables'   => [
            'kpi_events', 'kpi_sessions', 'kpi_event_definitions',
            'kpi_daily_sales', 'kpi_daily_traffic', 'kpi_daily_ux',
            'kpi_daily_products', 'kpi_daily_funnels',
            'kpi_daily_pages', 'kpi_daily_events', 'kpi_daily_interests', 'kpi_campaign_costs',
            'customer_profiles', 'customer_interests', 'customer_tags', 'customer_tag_user',
            'kpi_weekly_rollups', 'kpi_monthly_rollups',
            'kpi_webvitals', 'kpi_customer_rfm',
            'site_orders', 'site_orders_items',
            'site_products', 'site_products_items',
            'site_products_history', 'site_products_items_events',
            'site_products_reviews',
            'users', 'users_profile',
            'cart_storage', 'site_vouchers_list', 'user_credits',
            'site_categories', 'site_return_forms',
            'crm_companies', 'crm_offers',
            'weekly_reports', 'weekly_reports_products',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Rate limit (per user) for /bi-agent/chat — Laravel throttle syntax
    |--------------------------------------------------------------------------
    */
    'rate_limit' => env('NOVA_AI_REPORT_RATE_LIMIT', '30,1'),

    /*
    |--------------------------------------------------------------------------
    | Cost tracking
    |--------------------------------------------------------------------------
    */
    'log_usage' => env('NOVA_AI_REPORT_LOG_USAGE', true),

    /*
    |--------------------------------------------------------------------------
    | Sfera interesului (fila „Interese” și cardul de pe tabloul principal)
    |--------------------------------------------------------------------------
    | min_sessions: sub atâtea sesiuni într-o perioadă sfera arată ecranul explicativ, iar trendul nu se calculează.
    | cache_minutes: cât se ține răspunsul InterestTrends (perioadele se calculează pe zile încheiate, deci e stabil).
    */
    'interests' => [
        'min_sessions'  => env('NOVA_AI_REPORT_INTEREST_MIN_SESSIONS', 20),
        'cache_minutes' => 15,

        // Praguri ale secțiunilor de detaliu (fiecare listă arată de ce e goală sub prag).
        'table_min_sessions'   => 3,
        'min_product_views'    => 20,
        'min_list_impressions' => 50,
        'min_term_searches'    => 3,
        'min_page_views'       => 30,
        'paths_min_sessions'   => 20,
        'pairs_min_orders'     => 3,
        'pairs_min_buyers'     => 10,
    ],

    /*
    |--------------------------------------------------------------------------
    | Simulate a missing Kpi module (tests only)
    |--------------------------------------------------------------------------
    */
    'kpi_force_unavailable' => false,

];
