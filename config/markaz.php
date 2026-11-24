<?php

return [
    // Origin only, e.g. https://backoffice.example.com; endpoints include /api.
    'base_url' => env('MARKAZ_BASE_URL'),
    'connect_timeout' => (int) env('MARKAZ_CONNECT_TIMEOUT', 10),
    'timeout' => (int) env('MARKAZ_TIMEOUT', 30),
];
