<?php

return [
    'url' => env('RADIUS_URL'),
    'api_key' => env('RADIUS_API_KEY'),
    'timeout' => (int) env('RADIUS_TIMEOUT', 5),
];
