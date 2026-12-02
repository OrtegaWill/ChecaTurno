<?php

declare(strict_types=1);

namespace App\Actions\Devices;

use App\Enums\DeviceStatus;
use App\Models\AuthorizedDevice;
use App\Support\Audit;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Registra una computadora en PENDING y genera su primer código (SPEC-04 §3.1). */
final class CreateDevice
{
    public function __construct(private readonly IssueActivationCode $issue) {}

    /** @return array{device: AuthorizedDevice, code: string, expires_at: Carbon} */
    public function handle(string $name): array
    {
        return DB::transaction(function () use ($name): array {
            $device = AuthorizedDevice::create([
                'device_uuid' => (string) Str::uuid(),
                'name' => trim($name),
                'status' => DeviceStatus::Pending,
                'created_by_user_id' => Auth::id(),
            ]);
            Audit::record('device.created', $device, null, ['name' => $device->name]);

            return ['device' => $device] + $this->issue->handle($device);
        });
    }
}
