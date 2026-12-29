<?php

$defaultOrigins = env('APP_ENV', 'production') === 'local'
    ? [
        'http://localhost:5173',
        'http://127.0.0.1:5173',
        'https://ligamayor.mx',
        'https://www.ligamayor.mx',
    ]
    : [
        'https://ligamayor.mx',
        'https://www.ligamayor.mx',
    ];

$configuredOrigins = env('CORS_ALLOWED_ORIGINS');

return [

    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],

    'allowed_origins' => $configuredOrigins
        ? array_values(array_filter(array_map('trim', explode(',', (string) $configuredOrigins))))
        : $defaultOrigins,

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['Content-Type', 'Accept', 'Authorization', 'X-Requested-With', 'X-Session-Id'],

    'exposed_headers' => [],

    'max_age' => 600,

    'supports_credentials' => false,

];
