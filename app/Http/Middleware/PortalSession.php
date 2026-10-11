<?php

namespace App\Http\Middleware;

use App\Services\PatientPortal;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Exige sesión del guard `patient`, vigente y con portal activo para el paciente (idle timeout). */
class PortalSession
{
    public function __construct(private readonly PatientPortal $portal) {}

    public function handle(Request $request, Closure $next): Response
    {
        $patient = $this->portal->current();

        if ($patient === null) {
            return redirect()->route('portal.login');
        }

        if (! $patient->portal_enabled) {
            $this->portal->signOut();

            return redirect()->route('portal.login')->withErrors(['portal' => 'Su acceso al portal no está activo. Acuda al consultorio.']);
        }

        if ($this->portal->idleExpired()) {
            $this->portal->signOut();

            return redirect()->route('portal.login')->withErrors(['portal' => 'Su sesión se cerró por inactividad. Vuelva a ingresar.']);
        }

        session(['portal_last_activity' => now()->timestamp]);

        return $next($request);
    }
}
