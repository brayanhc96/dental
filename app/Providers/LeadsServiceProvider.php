<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/** Captación de prospectos (réplica DentalPin `leads`): límites de la entrada pública. */
class LeadsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        RateLimiter::for('leads-intake', fn (Request $request) => [
            // El cubo usa el SHA-256 de la clave, nunca la clave en claro.
            Limit::perMinute(5)->by('lead-key:'.hash('sha256', (string) $request->header('X-Lead-Key', ''))),
            Limit::perHour(30)->by('lead-ip:'.$request->ip()),
        ]);
    }
}
