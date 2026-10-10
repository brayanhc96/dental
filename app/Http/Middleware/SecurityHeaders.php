<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        if ($request->secure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        $csp = "default-src 'self'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'; "
            ."img-src 'self' data: blob:; font-src 'self' data: https://fonts.bunny.net; "
            ."style-src 'self' 'unsafe-inline' https://fonts.bunny.net; "
            ."script-src 'self' 'unsafe-inline' 'unsafe-eval'; "
            ."connect-src 'self' ws: wss: https://fonts.bunny.net;";

        $response->headers->set('Content-Security-Policy', $csp);

        return $response;
    }
}
