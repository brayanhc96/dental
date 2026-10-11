<?php

/*
|--------------------------------------------------------------------------
| API pública de reserva (M12)
|--------------------------------------------------------------------------
| Sin claves reales en el repositorio: todo viene de variables de entorno.
| Turnstile: sin TURNSTILE_SECRET_KEY el verificador rechaza siempre (fail closed).
*/

return [
    'allowed_origins' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('PUBLIC_API_ALLOWED_ORIGINS', '')),
    ))),

    'turnstile' => [
        'site_key' => env('TURNSTILE_SITE_KEY'),
        'secret' => env('TURNSTILE_SECRET_KEY'),
        'verify_url' => 'https://challenges.cloudflare.com/turnstile/v0/siteverify',
    ],

    'online_min_lead_minutes' => (int) env('ONLINE_BOOKING_MIN_LEAD_MINUTES', 120),
    'online_max_days_ahead' => (int) env('ONLINE_BOOKING_MAX_DAYS_AHEAD', 60),
    'online_cancel_min_hours' => (int) env('ONLINE_BOOKING_CANCEL_MIN_HOURS', 12),
    'clinic_id' => (int) env('PUBLIC_API_CLINIC_ID', 1),
    'whatsapp_number' => env('PUBLIC_API_WHATSAPP', ''),
    'slot_minutes' => 15,
    'max_active_bookings_per_patient' => 2,
    'idempotency_ttl_hours' => 24,
];
