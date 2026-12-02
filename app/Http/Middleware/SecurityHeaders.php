<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Cabeceras de seguridad (RNF-SEG-01/02). */
final class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        // En desarrollo Vite sirve desde otro origen; en producción todo es propio.
        $dev = app()->environment('local') && file_exists(public_path('hot'));
        $viteOrigin = $dev ? ' http://localhost:5173 http://127.0.0.1:5173 http://[::1]:5173' : '';

        $response->headers->set('Content-Security-Policy', implode('; ', [
            "default-src 'self'",
            "script-src 'self'".$viteOrigin,
            "style-src 'self' 'unsafe-inline'".$viteOrigin,
            "img-src 'self' data:",
            "font-src 'self' data:",
            "connect-src 'self'".($dev ? ' ws://localhost:5173 ws://127.0.0.1:5173 ws://[::1]:5173' : ''),
            "frame-ancestors 'none'",
            "base-uri 'self'",
            "form-action 'self'",
        ]));
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'same-origin');
        $response->headers->set('X-Frame-Options', 'DENY');

        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }
}
