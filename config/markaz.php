<?php

return [
    // Origin only, e.g. https://backoffice.example.com; endpoints include /api.
    'base_url' => env('MARKAZ_BASE_URL'),
    'connect_timeout' => (int) env('MARKAZ_CONNECT_TIMEOUT', 10),
    'timeout' => (int) env('MARKAZ_TIMEOUT', 30),
    'request_attempts' => 3,
    'cache_store' => env('MARKAZ_CACHE_STORE', env('CACHE_STORE', 'database')),
    'enabled' => (bool) env('MARKAZ_SYNC_ENABLED', false),
    'platforms' => array_values(array_filter(array_map('trim', explode(',', (string) env('MARKAZ_PLATFORMS', ''))))),
];
