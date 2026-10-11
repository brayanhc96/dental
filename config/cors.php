<?php

// API pública (M12): CORS solo para api/public/* y solo para los orígenes de PUBLIC_API_ALLOWED_ORIGINS.
return [
    'paths' => ['api/public/*'],
    'allowed_methods' => ['GET', 'POST', 'OPTIONS'],
    'allowed_origins' => array_values(array_filter(array_map('trim', explode(',', (string) env('PUBLIC_API_ALLOWED_ORIGINS', ''))))),
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['Content-Type', 'Idempotency-Key', 'X-Booking-Token'],
    'exposed_headers' => ['Retry-After'],
    'max_age' => 3600,
    'supports_credentials' => false,
];
