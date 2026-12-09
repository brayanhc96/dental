<?php

/*
 * Agenda: exportación ICS y check-in por QR (réplica DentalPin `agenda`, 2026-12-04).
 * Archivo NUEVO; no cambia ninguna configuración existente.
 */
return [
    // Minutos de validez del código QR de llegada (DentalPin: 15).
    'checkin_ttl_minutes' => 15,

    // Secreto propio para firmar los códigos QR. Si no se define, se deriva de APP_KEY
    // (en producción conviene uno propio: el código se imprime y lo escanea cualquiera).
    'checkin_secret' => env('AGENDA_CHECKIN_SECRET'),

    // Límites del canje público: por IP (por minuto) y por código (en 15 minutos).
    'checkin_ip_per_minute' => 20,
    'checkin_token_per_window' => 5,
];
