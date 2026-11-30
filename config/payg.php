<?php

return [
    'enabled' => (bool) env('PAYG_ENABLED', env('APP_ENV', 'production') !== 'production'),
    'service_url' => env('PAYG_SERVICE_URL', 'http://payg:8085'),
    'secret' => env('PAYG_SECRET', ''),
    'static_qris' => env('PAYG_QRIS_STATIC_PAYLOAD', ''),
    'webhook_url' => env('PAYG_WEBHOOK_URL', 'http://nginx/api/internal/payg/webhook'),
    'timeout' => (int) env('PAYG_TIMEOUT', 10),
];
