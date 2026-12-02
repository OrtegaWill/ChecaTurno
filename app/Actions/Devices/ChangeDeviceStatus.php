<?php

declare(strict_types=1);

namespace App\Actions\Devices;

use App\Enums\DeviceStatus;
use App\Models\AuthorizedDevice;
use App\Support\Audit;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Desactivar, reactivar y revocar (SPEC-04 §3.3). Surten efecto en la siguiente solicitud (RNF-DEV-02). */
final class ChangeDeviceStatus
{
    public function disable(AuthorizedDevice $device): void
    {
        $this->transition($device, [DeviceStatus::Active], function (AuthorizedDevice $d): array {
            $d->update(['status' => DeviceStatus::Disabled, 'disabled_at' => now(), 'disabled_by_user_id' => Auth::id()]);

            return ['device.disabled', null];
        });
    }

    public function enable(AuthorizedDevice $device): void
    {
        $this->transition($device, [DeviceStatus::Disabled], function (AuthorizedDevice $d): array {
            $d->update(['status' => DeviceStatus::Active, 'disabled_at' => null, 'disabled_by_user_id' => null]);

            return ['device.enabled', null];
        });
    }

    public function revoke(AuthorizedDevice $device, string $reason): void
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Escribe el motivo de la revocación.']);
        }

        $this->transition($device, [DeviceStatus::Pending, DeviceStatus::Active, DeviceStatus::Disabled], function (AuthorizedDevice $d) use ($reason): array {
            // El hash del token se conserva para poder detectar REVOKED_DEVICE_USED.
            $d->update(['status' => DeviceStatus::Revoked, 'revoked_at' => now(), 'revoked_by_user_id' => Auth::id(), 'revocation_reason' => mb_substr($reason, 0, 255)]);
            $d->activationCodes()->whereNull('used_at')->where('expires_at', '>', now())->update(['expires_at' => now()]);

            return ['device.revoked', "Motivo: {$reason}"];
        });
    }

    /**
     * @param  list<DeviceStatus>  $from
     * @param  callable(AuthorizedDevice): array{0: string, 1: ?string}  $apply
     */
    private function transition(AuthorizedDevice $device, array $from, callable $apply): void
    {
        DB::transaction(function () use ($device, $from, $apply): void {
            $locked = AuthorizedDevice::whereKey($device->getKey())->lockForUpdate()->firstOrFail();
            if (! in_array($locked->status, $from, true)) {
                throw ValidationException::withMessages(['device' => 'Esa acción no aplica al estado actual del equipo.']);
            }

            $before = $locked->status->value;
            [$action, $description] = $apply($locked);
            Audit::record($action, $locked, ['status' => $before], ['status' => $locked->status->value], $description);
        });
    }
}
