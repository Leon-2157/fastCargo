<?php

return [
    'enabled' => (bool) env('WAG_ENABLED', env('APP_ENV', 'production') !== 'production'),
    'base_url' => env('WAG_BASE_URL', 'http://wag:8080'),
    'secret' => env('WAG_SECRET'),
    'timeout' => (int) env('WAG_TIMEOUT', 15),
];
