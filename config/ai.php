<?php

return [
    'enabled' => (bool) env('AI_ENABLED', env('APP_ENV', 'production') !== 'production'),

    'default' => env('AI_DEFAULT_PROVIDER', 'custom'),

    'timeout' => (int) env('AI_TIMEOUT', 30),

    'fallback_enabled' => (bool) env('AI_FALLBACK_ENABLED', true),

    'providers' => [
        'custom' => [
            'name' => env('CUSTOM_AI_NAME', 'Custom AI'),
            'base_url' => env('CUSTOM_AI_BASE_URL', ''),
            'api_key' => env('CUSTOM_AI_API_KEY'),
            'model' => env('CUSTOM_AI_MODEL', ''),
        ],
        'rest_llm' => [
            'name' => env('REST_LLM_NAME', 'Primary REST LLM'),
            'base_url' => env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta'),
            'api_key' => env('GEMINI_API_KEY'),
            'model' => env('GEMINI_MODEL', 'gemini-flash-lite-latest'),
        ],
        'gemini' => [
            'base_url' => env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta'),
            'api_key' => env('GEMINI_API_KEY'),
            'model' => env('GEMINI_MODEL', 'gemini-flash-lite-latest'),
        ],
    ],
];
