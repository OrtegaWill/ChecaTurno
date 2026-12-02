<?php

declare(strict_types=1);

namespace App\Actions\Requests;

use App\Enums\PermissionType;
use App\Enums\RequestStatus;
use App\Exceptions\RequestRejected;
use App\Models\Employee;
use App\Models\PermissionRequest;
use App\Models\User;
use App\Models\VacationRequest;
use App\Support\Audit;
use App\Support\CompanyTime;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** El empleado solicita un permiso por horas o días, con motivo obligatorio (RF-PER-01, RF-PER-02). */
final class RequestPermission
{
    /**
     * @param  string  $startLocal  `Y-m-d H:i` en la zona de la empresa
     * @param  string  $endLocal  `Y-m-d H:i` en la zona de la empresa
     *
     * @throws RequestRejected
     */
    public function handle(User $user, Employee $employee, PermissionType $type, string $startLocal, string $endLocal, string $reason): PermissionRequest
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new RequestRejected('El motivo es obligatorio.');
        }

        $start = $this->parse($startLocal);
        $end = $this->parse($endLocal);
        if ($end->lte($start)) { // RF-PER-02
            throw new RequestRejected('La hora final debe ser posterior a la inicial.');
        }

        return DB::transaction(function () use ($user, $employee, $type, $start, $end, $reason): PermissionRequest {
            Employee::query()->whereKey($employee->id)->lockForUpdate()->firstOrFail();

            if (self::overlapsApproved($employee->id, $start, $end)) {
                throw new RequestRejected('El rango se traslapa con un permiso o unas vacaciones ya aprobados.');
            }

            $request = PermissionRequest::create([
                'employee_id' => $employee->id,
                'permission_type' => $type->value,
                'start_at' => $start,
                'end_at' => $end,
                'reason' => mb_substr($reason, 0, 500),
                'status' => RequestStatus::Pending->value,
                'requested_at' => now(),
            ]);

            Audit::record('permission.requested', $request, null, ['type' => $type->value], "Permiso solicitado por el empleado #{$employee->id} (usuario #{$user->id})");

            return $request;
        });
    }

    /** RF-PER-02: traslape con un permiso aprobado o con vacaciones aprobadas (por día local). */
    public static function overlapsApproved(int $employeeId, CarbonImmutable $start, CarbonImmutable $end, ?int $ignorePermissionId = null): bool
    {
        $permissions = PermissionRequest::query()->where('employee_id', $employeeId)->where('status', RequestStatus::Approved->value)
            ->when($ignorePermissionId !== null, fn ($q) => $q->where('id', '!=', $ignorePermissionId))
            ->where('start_at', '<', $end)->where('end_at', '>', $start)->exists();

        $vacations = VacationRequest::query()->where('employee_id', $employeeId)->where('status', RequestStatus::Approved->value)
            ->whereDate('start_date', '<=', CompanyTime::toLocal($end)->toDateString())
            ->whereDate('end_date', '>=', CompanyTime::toLocal($start)->toDateString())->exists();

        return $permissions || $vacations;
    }

    private function parse(string $local): CarbonImmutable
    {
        try {
            $date = CarbonImmutable::createFromFormat('Y-m-d H:i', $local, CompanyTime::timezone());
        } catch (\Throwable) {
            $date = null;
        }
        if ($date === null) {
            throw new RequestRejected('La fecha y hora no son válidas.');
        }

        return $date->utc();
    }
}
