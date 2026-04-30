<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Cache TTL (seconds)
    |--------------------------------------------------------------------------
    | How long to cache KPI query results. Faza 4 will tune this per endpoint.
    */
    'cache_ttl' => env('NOVA_AI_REPORT_CACHE_TTL', 300),

    /*
    |--------------------------------------------------------------------------
    | Default Compare Mode
    |--------------------------------------------------------------------------
    | How to compute the comparison period when no compare_from/compare_to are
    | provided. Supported: "previous_period", "previous_year"
    */
    'default_compare_mode' => env('NOVA_AI_REPORT_COMPARE_MODE', 'previous_period'),

    /*
    |--------------------------------------------------------------------------
    | OpenRouter (Faza 5 — AI Insights)
    |--------------------------------------------------------------------------
    | API key and model to use when generating natural-language KPI commentary.
    | Leave empty until Faza 5 is implemented.
    */
    'openrouter' => [
        'api_key' => env('OPENROUTER_API_KEY', ''),
        'model'   => env('NOVA_AI_REPORT_MODEL', 'google/gemini-flash-1.5'),
    ],

];
