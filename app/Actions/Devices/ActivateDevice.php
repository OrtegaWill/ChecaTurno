<?php

declare(strict_types=1);

namespace App\Actions\Devices;

use App\Enums\DeviceStatus;
use App\Models\AuthorizedDevice;
use App\Models\DeviceActivationCode;
use App\Support\Audit;
use App\Support\DeviceCredential;
use App\Support\DeviceNetwork;
use Illuminate\Support\Facades\DB;

/**
 * Canjea un código por un token nuevo (SPEC-04 §3.1). Todo en una transacción con bloqueo: un código
 * no puede usarse dos veces ni activar otro equipo (RNF-DEV-05). Devuelve el token en claro o null.
 */
final class ActivateDevice
{
    public function handle(?string $code): ?string
    {
        if ($code === null) {
            return null;
        }

        return DB::transaction(function () use ($code): ?string {
            $record = DeviceActivationCode::where('code_hash', DeviceCredential::hash($code))->lockForUpdate()->first();

            if ($record === null || $record->used_at !== null || $record->expires_at->isPast()) {
                return null;
            }

            $device = AuthorizedDevice::whereKey($record->device_id)->lockForUpdate()->first();
            if ($device === null || ! in_array($device->status, [DeviceStatus::Pending, DeviceStatus::Revoked], true)) {
                return null;
            }

            $token = DeviceCredential::newToken();
            $reauthorized = $device->status === DeviceStatus::Revoked;

            $record->update(['used_at' => now()]);
            $device->update([
                'token_hash' => DeviceCredential::hash($token), // reemplaza al anterior: el token viejo muere
                'status' => DeviceStatus::Active,
                'activated_at' => now(),
                'disabled_at' => null,
                'disabled_by_user_id' => null,
                'revoked_at' => null,
                'revoked_by_user_id' => null,
                'revocation_reason' => null,
                'last_ip' => request()->ip(),
                'usual_network' => DeviceNetwork::of(request()->ip()), // nueva credencial, nueva red habitual
                'ip_anomaly_at' => null,
                'ip_anomaly_ip' => null,
                'user_agent_summary' => DeviceCredential::summarizeAgent(request()->userAgent()),
            ]);

            Audit::record($reauthorized ? 'device.reactivated_after_revocation' : 'device.activated', $device);

            return $token;
        });
    }
}
