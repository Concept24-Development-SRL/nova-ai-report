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
        'primary'   => env('NOVA_AI_REPORT_MODEL_PRIMARY', 'anthropic/claude-sonnet-4.6'),
        'fast'      => env('NOVA_AI_REPORT_MODEL_FAST', 'google/gemini-3-flash-preview'),
        'reasoning' => env('NOVA_AI_REPORT_MODEL_REASONING', 'anthropic/claude-opus-4.7'),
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
        ['id' => 'google/gemini-3-flash-preview',  'label' => 'Gemini 3 Flash',    'vendor' => 'Google',    'tier' => 'fast',      'speed' => 'fast',      'price_in' => 0.30,  'price_out' => 2.50],
        ['id' => 'google/gemma-4-31b-it',          'label' => 'Gemma 4 31B',       'vendor' => 'Google',    'tier' => 'primary',   'speed' => 'balanced',  'price_in' => 0.13,  'price_out' => 0.38],
        ['id' => 'openai/gpt-4.1-mini',            'label' => 'GPT-4.1 Mini',      'vendor' => 'OpenAI',    'tier' => 'fast',      'speed' => 'fast',      'price_in' => 0.40,  'price_out' => 1.60],
        ['id' => 'x-ai/grok-4.1-fast',            'label' => 'Grok 4.1 Fast',     'vendor' => 'xAI',       'tier' => 'fast',      'speed' => 'fast',      'price_in' => 0.20,  'price_out' => 0.50],
        // ── Balanced ──────────────────────────────────────────────────────────
        ['id' => 'anthropic/claude-sonnet-4.6',    'label' => 'Claude Sonnet 4.6', 'vendor' => 'Anthropic', 'tier' => 'primary',   'speed' => 'balanced',  'price_in' => 3.00,  'price_out' => 15.00],
        ['id' => 'moonshotai/kimi-k2',             'label' => 'Kimi K2',           'vendor' => 'Moonshot',  'tier' => 'primary',   'speed' => 'balanced',  'price_in' => 0.57,  'price_out' => 2.30],
        ['id' => 'openai/o4-mini',                 'label' => 'o4-mini',           'vendor' => 'OpenAI',    'tier' => 'primary',   'speed' => 'balanced',  'price_in' => 1.10,  'price_out' => 4.40],
        // ── Reasoning ─────────────────────────────────────────────────────────
        ['id' => 'openai/o3',                      'label' => 'o3',                'vendor' => 'OpenAI',    'tier' => 'reasoning', 'speed' => 'reasoning', 'price_in' => 2.00,  'price_out' => 8.00],
        ['id' => 'openai/gpt-5.4',                 'label' => 'GPT-5.4',           'vendor' => 'OpenAI',    'tier' => 'reasoning', 'speed' => 'reasoning', 'price_in' => 2.50,  'price_out' => 15.00],
        ['id' => 'google/gemini-3.1-pro-preview',  'label' => 'Gemini 3.1 Pro',    'vendor' => 'Google',    'tier' => 'reasoning', 'speed' => 'reasoning', 'price_in' => 2.00,  'price_out' => 12.00],
        ['id' => 'anthropic/claude-opus-4.7',      'label' => 'Claude Opus 4.7',   'vendor' => 'Anthropic', 'tier' => 'reasoning', 'speed' => 'reasoning', 'price_in' => 15.00, 'price_out' => 75.00],
    ],

    'default_model' => env('NOVA_AI_REPORT_DEFAULT_MODEL', 'anthropic/claude-sonnet-4.6'),

    'timeouts' => [
        'primary'   => env('NOVA_AI_REPORT_TIMEOUT_PRIMARY', 120),
        'fast'      => env('NOVA_AI_REPORT_TIMEOUT_FAST', 120),
        'reasoning' => env('NOVA_AI_REPORT_TIMEOUT_REASONING', 120),
    ],

    'temperature' => env('NOVA_AI_REPORT_TEMPERATURE', 0.1),
    'max_tokens'  => env('NOVA_AI_REPORT_MAX_TOKENS', 4096),

    /*
    |--------------------------------------------------------------------------
    | BI Agent — tool-call loop safety cap
    |--------------------------------------------------------------------------
    */
    'max_tool_iterations' => env('NOVA_AI_REPORT_MAX_TOOL_ITERATIONS', 30),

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

];
