<?php

return [
    'enabled' => (bool) env('PILOT_ENABLED', false),
    'emails' => array_filter(array_map('trim', explode(',', strtolower((string) env('PILOT_EMAILS', ''))))),
    'phones' => array_filter(array_map('trim', explode(',', (string) env('PILOT_PHONES', '')))),
];
