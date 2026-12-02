<?php

declare(strict_types=1);

use App\Http\Middleware\EnsureSessionIsValid;
use App\Http\Middleware\SecurityHeaders;
use App\Support\Audit;
use App\Support\DeviceCredential;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Hostinger: IP real vía X-Forwarded-For (H12). `*` confía en cualquier intermediario; si el hosting publica
        // las IP de su proxy, fíjelas en TRUSTED_PROXIES (separadas por comas) para que nadie falsifique su IP.
        $middleware->trustProxies(at: ($proxies = (string) env('TRUSTED_PROXIES', '*')) === '*' ? '*' : array_map('trim', explode(',', $proxies)));
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('home'));
        // RNF-DEV-03: la cookie del equipo no se cifra con APP_KEY; rotar la clave no revoca equipos.
        $middleware->encryptCookies(except: [DeviceCredential::COOKIE]);
        $middleware->web(append: [SecurityHeaders::class]);
        $middleware->appendToGroup('web', EnsureSessionIsValid::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // CA-ROL-01: un acceso denegado a un usuario autenticado queda en eventos de seguridad.
        $exceptions->render(function (AccessDeniedHttpException $e, Request $request) {
            if ($request->user() !== null) {
                try {
                    Audit::security('ACCESS_DENIED', details: mb_substr($request->method().' /'.ltrim($request->path(), '/'), 0, 200));
                } catch (Throwable) {
                    // No impedir la respuesta 403 si falla el registro.
                }
            }

            return null;
        });

        // RNF-LOG-03 / CA-AUT-04: página amigable con identificador de incidente, sin detalles técnicos.
        $exceptions->render(function (Throwable $e, Request $request) {
            if (config('app.debug') || $e instanceof HttpExceptionInterface || $request->expectsJson()) {
                return null;
            }
            if ($e instanceof ValidationException
                || $e instanceof AuthenticationException
                || $e instanceof AuthorizationException
                || $e instanceof TokenMismatchException) {
                return null;
            }

            $incident = 'error-'.strtoupper(Str::random(8));
            // Solo clase y ubicación: el mensaje puede incluir datos (p. ej. valores SQL) (RNF-LOG-02).
            Log::error($incident, ['exception' => $e::class, 'file' => basename($e->getFile()), 'line' => $e->getLine()]);

            return response()->view('errors.incident', ['incident' => $incident], 500);
        });
    })->create();
