<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\DeviceStatus;
use App\Models\AuthorizedDevice;
use App\Support\Audit;
use App\Support\DeviceCredential;
use App\Support\DeviceNetwork;
use App\Support\Settings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * Solo un navegador con la credencial de una computadora ACTIVA puede usar el checador (SPEC-04 §3.2).
 * Se evalúa en cada solicitud, sin caché: revocar o desactivar surte efecto en la siguiente (RNF-DEV-02).
 * Los rechazos quedan en eventos de seguridad (RF-DEV-09) sin guardar la credencial.
 */
final class EnsureAuthorizedDevice
{
    public const ATTRIBUTE = 'authorized_device';

    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->cookies->get(DeviceCredential::COOKIE);
        $device = is_string($token) && $token !== ''
            ? AuthorizedDevice::where('token_hash', DeviceCredential::hash($token))->first()
            : null;

        if ($device === null || ! hash_equals((string) $device->token_hash, DeviceCredential::hash((string) $token))) {
            return $this->reject($request, 'UNAUTHORIZED_DEVICE', null);
        }

        if ($device->status === DeviceStatus::Revoked) {
            return $this->reject($request, 'REVOKED_DEVICE_USED', $device);
        }
        if ($device->status !== DeviceStatus::Active) {
            return $this->reject($request, 'UNAUTHORIZED_DEVICE', $device, 'Equipo desactivado');
        }
        if (! $this->ipAllowed((string) $request->ip())) {
            return $this->reject($request, 'UNAUTHORIZED_DEVICE', $device, 'IP fuera de las permitidas');
        }

        $this->flagAnomalousIp($device, $request);
        $this->touch($device, $request);
        $request->attributes->set(self::ATTRIBUTE, $device);

        $response = $next($request);
        $response->headers->setCookie(DeviceCredential::cookie((string) $token)); // renueva la caducidad
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    private function reject(Request $request, string $type, ?AuthorizedDevice $device, ?string $details = null): Response
    {
        Audit::security($type, null, $details, $device?->getKey());

        if ($request->expectsJson()) {
            return response()->json(['message' => 'Equipo no autorizado'], 403)->header('Cache-Control', 'no-store');
        }

        return response()->view('clock.unauthorized', [], 403)->header('Cache-Control', 'no-store');
    }

    /** RNF-DEV-06: restricción opcional por IP o rangos CIDR. */
    private function ipAllowed(string $ip): bool
    {
        if (! (bool) Settings::get('device_ip_restriction_enabled', false)) {
            return true;
        }

        $allowed = Settings::get('device_allowed_ips', []);

        return is_array($allowed) && $allowed !== [] && IpUtils::checkIp($ip, array_map('strval', $allowed));
    }

    /**
     * SPEC-04 §5.2: marca de advertencia cuando la IP sale de la red habitual del equipo (copia de credencial
     * o cambio de red). La primera IP vista fija la red habitual; el administrador confirma o revoca.
     */
    private function flagAnomalousIp(AuthorizedDevice $device, Request $request): void
    {
        $network = DeviceNetwork::of($request->ip());
        if ($network === null) {
            return;
        }

        if ($device->usual_network === null) {
            AuthorizedDevice::whereKey($device->getKey())->update(['usual_network' => $network]);

            return;
        }

        if ($network === $device->usual_network || $device->ip_anomaly_at !== null) {
            return;
        }

        AuthorizedDevice::whereKey($device->getKey())->update(['ip_anomaly_at' => now(), 'ip_anomaly_ip' => $request->ip()]);
        Audit::security('DEVICE_IP_ANOMALY', null, "Equipo #{$device->getKey()} usado fuera de su red habitual", $device->getKey());
    }

    /** Máximo una escritura por minuto por equipo (SPEC-04 §3.2). */
    private function touch(AuthorizedDevice $device, Request $request): void
    {
        if ($device->last_used_at !== null && $device->last_used_at->gt(now()->subMinute())) {
            return;
        }

        AuthorizedDevice::whereKey($device->getKey())->update([
            'last_used_at' => now(),
            'last_ip' => $request->ip(),
            'user_agent_summary' => DeviceCredential::summarizeAgent($request->userAgent()),
        ]);
    }
}
