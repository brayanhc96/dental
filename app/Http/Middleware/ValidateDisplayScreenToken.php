<?php

namespace App\Http\Middleware;

use App\Models\DisplayScreen;
use App\Support\ClinicContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ValidateDisplayScreenToken
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $code = (string) $request->route('code');
        $token = (string) $request->query('token', '');

        $screen = DisplayScreen::query()
            ->withoutGlobalScope('clinic')
            ->where('code', $code)
            ->where('is_active', true)
            ->first();

        if ($screen === null || ! $screen->tokenMatches($token)) {
            abort(403, 'Acceso no autorizado a esta pantalla.');
        }

        ClinicContext::set((int) $screen->clinic_id);
        $request->attributes->set('displayScreen', $screen);

        return $next($request);
    }
}
