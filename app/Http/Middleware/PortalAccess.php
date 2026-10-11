<?php

namespace App\Http\Middleware;

use App\Services\PatientPortal;
use App\Support\ClinicContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Activa el contexto de clínica del portal y corta si el portal está desactivado (M12B). */
class PortalAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        ClinicContext::set((int) config('public_api.clinic_id', 1));

        if (! app(PatientPortal::class)->portalOpen()) {
            abort(503, 'El portal no está disponible por el momento.');
        }

        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate');

        return $response;
    }
}
