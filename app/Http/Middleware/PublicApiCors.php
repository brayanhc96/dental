<?php

namespace App\Http\Middleware;

use App\Support\ClinicContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * API pública (M12): CORS solo para la lista PUBLIC_API_ALLOWED_ORIGINS, rechazo de Origin no permitido,
 * POST sin Origin permitido rechazado, y contexto de clínica fijado en public_api.clinic_id.
 */
final class PublicApiCors
{
    private const HEADERS = 'Content-Type, Idempotency-Key, X-Booking-Token';

    public function handle(Request $request, Closure $next): Response
    {
        ClinicContext::set((int) config('public_api.clinic_id', 1));

        $origin = $request->headers->get('Origin');
        $allowed = (array) config('public_api.allowed_origins', []);
        $originAllowed = $origin !== null && in_array($origin, $allowed, true);

        if ($origin !== null && ! $originAllowed) {
            return $this->error(403, 'origin_not_allowed', 'Origen no permitido.');
        }

        if ($request->isMethod('POST') && ! $originAllowed) {
            return $this->error(403, 'origin_not_allowed', 'Origen no permitido.');
        }

        if ($request->isMethod('OPTIONS')) {
            return $this->withCors(response('', 204), $origin);
        }

        return $this->withCors($next($request), $originAllowed ? $origin : null);
    }

    private function withCors(Response $response, ?string $origin): Response
    {
        if ($origin !== null) {
            $response->headers->set('Access-Control-Allow-Origin', $origin);
            $response->headers->set('Access-Control-Allow-Methods', 'GET, POST, OPTIONS');
            $response->headers->set('Access-Control-Allow-Headers', self::HEADERS);
            $response->headers->set('Access-Control-Expose-Headers', 'Retry-After');
            $response->headers->set('Access-Control-Max-Age', '3600');
            $response->headers->set('Access-Control-Allow-Credentials', 'false');
        }

        $response->headers->set('Vary', 'Origin', false);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    private function error(int $status, string $code, string $message): Response
    {
        return response()->json(['code' => $code, 'message' => $message], $status);
    }
}
