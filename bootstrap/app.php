<?php

use App\Exceptions\DomainRuleException;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\EnsureStaffWebGuard;
use App\Http\Middleware\PortalAccess;
use App\Http\Middleware\PortalSession;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\ValidateDisplayScreenToken;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            SecurityHeaders::class,
            EnsureStaffWebGuard::class,
            EnsurePasswordChanged::class,
        ]);

        $middleware->alias([
            'display.token' => ValidateDisplayScreenToken::class,
            'portal' => PortalAccess::class,
            'portal.auth' => PortalSession::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // API: siempre JSON en español, sin trazas ni textos en inglés (spec §4.5.6, defecto D12).
        $exceptions->render(function (Throwable $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }
            if ($e instanceof DomainRuleException) {
                return response()->json(['message' => $e->getMessage(), 'code' => $e->errorCode], 409);
            }
            if ($e instanceof ValidationException) {
                return response()->json(['message' => 'Revisa los datos enviados.', 'errors' => $e->errors()], 422);
            }
            $status = match (true) {
                $e instanceof HttpExceptionInterface => $e->getStatusCode(),
                $e instanceof AuthenticationException => 401,
                $e instanceof AuthorizationException => 403,
                $e instanceof ModelNotFoundException => 404,
                default => 500,
            };
            $message = match ($status) {
                429 => 'Demasiadas solicitudes. Espera un momento e inténtalo otra vez.',
                500 => 'Ocurrió un error inesperado. Inténtalo nuevamente.',
                default => __(Response::$statusTexts[$status] ?? 'Error'),
            };

            if ($status === 429) {
                return response()->json(['code' => 'too_many_requests', 'message' => $message], 429, $e instanceof HttpExceptionInterface ? $e->getHeaders() : []);
            }

            return response()->json(['message' => $message], $status, $e instanceof HttpExceptionInterface ? $e->getHeaders() : []);
        });
    })->create();
