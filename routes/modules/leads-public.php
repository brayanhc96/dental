<?php

use App\Http\Controllers\Api\Public\LeadIntakeController;
use Illuminate\Support\Facades\Route;

/*
| Entrada pública de prospectos (réplica DentalPin `leads`). Ruta real: POST /api/public/v1/leads/intake
| Grupo `api` (sin sesión ni CSRF). Autenticación: cabecera X-Lead-Key; la clínica sale de la clave.
| Sin PublicApiCors a propósito: la integración prevista es un POST de servidor a servidor (WordPress,
| Zapier, n8n) que no envía Origin, y ese middleware exige un Origin permitido y fija la clínica 1.
| Límites: 5/min por clave (hash) y 30/hora por IP (RateLimiter `leads-intake` en LeadsServiceProvider).
*/
Route::prefix('public/v1')->group(function (): void {
    Route::post('leads/intake', [LeadIntakeController::class, 'store'])
        ->middleware('throttle:leads-intake')
        ->name('leads.public.intake');
});
