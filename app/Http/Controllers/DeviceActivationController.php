<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Devices\ActivateDevice;
use App\Support\Audit;
use App\Support\DeviceCredential;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

/**
 * Activación desde la computadora destino, sin iniciar sesión: el código es la autorización (RF-DEV-03).
 * 5 fallos desde una IP en 10 minutos bloquean temporalmente y quedan como ACTIVATION_FAILED (CA-DEV-06).
 */
final class DeviceActivationController extends Controller
{
    private const MAX_ATTEMPTS = 5;

    private const DECAY_SECONDS = 600;

    public function show(): View
    {
        return view('clock.activate');
    }

    public function store(Request $request, ActivateDevice $activate): RedirectResponse
    {
        $input = $request->validate(['code' => ['required', 'string', 'max:20']], [
            'code.required' => 'Escribe el código de activación.',
        ]);

        $key = 'device-activation:'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            Audit::security('ACTIVATION_FAILED', details: 'Bloqueo temporal por intentos fallidos');

            return back()->withErrors(['code' => 'Demasiados intentos. Espera unos minutos e inténtalo de nuevo.']);
        }

        $token = $activate->handle(DeviceCredential::normalizeCode($input['code']));

        if ($token === null) {
            RateLimiter::hit($key, self::DECAY_SECONDS);
            Audit::security('ACTIVATION_FAILED', details: 'Código no válido o vencido');

            return back()->withErrors(['code' => 'Código no válido o vencido.']);
        }

        RateLimiter::clear($key);

        return redirect()->route('clock.show')->withCookie(DeviceCredential::cookie($token));
    }
}
