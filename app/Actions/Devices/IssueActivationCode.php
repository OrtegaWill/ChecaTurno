<?php

declare(strict_types=1);

namespace App\Actions\Devices;

use App\Enums\DeviceStatus;
use App\Models\AuthorizedDevice;
use App\Support\Audit;
use App\Support\DeviceCredential;
use App\Support\Settings;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Genera un código de activación para un equipo pendiente (RF-DEV-02) o revocado (reautorización,
 * RF-DEV-08). Invalida los códigos anteriores sin usar. Devuelve el código en claro: se muestra una sola vez.
 */
final class IssueActivationCode
{
    /** @return array{code: string, expires_at: Carbon} */
    public function handle(AuthorizedDevice $device): array
    {
        return DB::transaction(function () use ($device): array {
            $device = AuthorizedDevice::whereKey($device->getKey())->lockForUpdate()->firstOrFail();

            if (! in_array($device->status, [DeviceStatus::Pending, DeviceStatus::Revoked], true)) {
                throw ValidationException::withMessages([
                    'device' => 'Solo se puede generar un código para equipos pendientes o revocados.',
                ]);
            }

            $device->activationCodes()->whereNull('used_at')->where('expires_at', '>', now())->update(['expires_at' => now()]);

            $code = DeviceCredential::newCode();
            $minutes = max(1, (int) Settings::get('activation_code_minutes', 15));
            $record = $device->activationCodes()->create([
                'code_hash' => DeviceCredential::hash($code),
                'purpose' => $device->status === DeviceStatus::Revoked ? 'REAUTHORIZATION' : 'ACTIVATION',
                'expires_at' => now()->addMinutes($minutes),
                'created_by_user_id' => Auth::id(),
            ]);

            Audit::record(
                $record->purpose === 'REAUTHORIZATION' ? 'device.reauthorized' : 'device.code_issued',
                $device,
                description: "Código de activación generado (vigencia {$minutes} min).",
            );

            return ['code' => $code, 'expires_at' => $record->expires_at];
        });
    }
}
