<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** El guard `patient` del portal no debe acceder a rutas del personal (M12B). */
class EnsureStaffWebGuard
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('portal', 'portal/*')) {
            return $next($request);
        }

        if (Auth::guard('patient')->check()) {
            return redirect()->route('login');
        }

        return $next($request);
    }
}
