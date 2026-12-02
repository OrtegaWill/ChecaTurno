<?php

declare(strict_types=1);

namespace App\Actions\Devices;

use App\Enums\DeviceStatus;
use App\Models\AuthorizedDevice;
use App\Support\Audit;
use App\Support\DeviceNetwork;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Revisión mensual de equipos activos y confirmación de cambio de IP (SPEC-04 §5, puntos 2 y 5). */
final class ReviewDevices
{
    public const REVIEW_DAYS = 30;

    public const SETTING = 'devices_last_reviewed_at';

    /** ¿Toca revisar? Sin revisión previa se cuenta desde la activación más antigua de un equipo activo. */
    public static function isDue(): bool
    {
        $reference = Settings::get(self::SETTING);
        $reference = is_string($reference) && $reference !== '' ? CarbonImmutable::parse($reference) : null;

        if ($reference === null) {
            $oldest = AuthorizedDevice::where('status', DeviceStatus::Active->value)->min('activated_at');
            if ($oldest === null) {
                return false;
            }
            $reference = CarbonImmutable::parse($oldest);
        }

        return $reference->lte(now()->subDays(self::REVIEW_DAYS));
    }

    public function markReviewed(?int $userId): void
    {
        DB::transaction(function () use ($userId): void {
            Settings::set(self::SETTING, now()->toIso8601String(), $userId);
            Audit::record('devices.reviewed', null, null, null, 'Revisión mensual de equipos realizada');
        });
    }

    /** El administrador reconoce la red nueva como habitual y se quita la marca. */
    public function confirmNetwork(AuthorizedDevice $device): void
    {
        DB::transaction(function () use ($device): void {
            $device->update([
                'usual_network' => DeviceNetwork::of($device->ip_anomaly_ip) ?? $device->usual_network,
                'ip_anomaly_at' => null,
                'ip_anomaly_ip' => null,
            ]);
            Audit::record('device.network_confirmed', $device, null, null, 'Cambio de IP confirmado como habitual');
        });
    }
}
