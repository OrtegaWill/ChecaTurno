<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cierra la sesión si el usuario se desactivó (RNF-AUD/AUT-06, CA-AUT-02), si cambió su rol
 * (RN-ROL-05, CA-ROL-05) o si superó el tiempo de inactividad de su rol (RNF-AUT-04).
 */
final class EnsureSessionIsValid
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null) {
            return $next($request);
        }

        $reason = null;

        if (! $user->is_active) {
            $reason = 'Tu cuenta está desactivada.';
        } elseif ($request->session()->get('auth_role_id') !== $user->role_id) {
            $reason = 'Tus permisos cambiaron. Inicia sesión de nuevo.';
        } else {
            $last = (int) $request->session()->get('last_activity_at', time());
            if (time() - $last > $user->roleName()->idleMinutes() * 60) {
                $reason = 'Tu sesión expiró por inactividad.';
            }
        }

        if ($reason !== null) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->with('status', $reason);
        }

        $request->session()->put('last_activity_at', time());

        return $next($request);
    }
}
