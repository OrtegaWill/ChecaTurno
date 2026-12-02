<?php

declare(strict_types=1);

namespace App\Support\Attendance;

use App\Enums\JustificationType;
use App\Enums\RequestStatus;
use App\Models\Employee;
use App\Models\PermissionRequest;
use App\Models\VacationRequest;
use Carbon\CarbonInterface;

/**
 * ¿Una vacación o permiso aprobado cubre este día o este instante? (RN-ASI-11, RN-ASI-12, RF-PER-04.)
 * Se resuelve por el contenedor para poder sustituirla en pruebas.
 */
class DayCoverage
{
    /** El día laboral completo queda cubierto: no genera falta ni retardo (RN-ASI-11). */
    public function covers(Employee $employee, string $workDate): bool
    {
        return $this->vacationOn($employee, $workDate) !== null || $this->permissionCovering($employee, $workDate) !== null;
    }

    /** Vacación aprobada que incluye la fecha local `Y-m-d`. */
    public function vacationOn(Employee $employee, string $workDate): ?VacationRequest
    {
        return VacationRequest::query()
            ->where('employee_id', $employee->id)->where('status', RequestStatus::Approved->value)
            ->whereDate('start_date', '<=', $workDate)->whereDate('end_date', '>=', $workDate)
            ->first();
    }

    /** Permiso aprobado que cubre desde la entrada hasta la salida esperadas del día (permiso por día completo). */
    public function permissionCovering(Employee $employee, string $workDate): ?PermissionRequest
    {
        $plan = WorkdayPlan::for($employee, $workDate);
        if ($plan->start === null || $plan->end === null) {
            return null;
        }

        return PermissionRequest::query()
            ->where('employee_id', $employee->id)->where('status', RequestStatus::Approved->value)
            ->where('start_at', '<=', $plan->start->utc())->where('end_at', '>=', $plan->end->utc())
            ->first();
    }

    /** Permiso aprobado dentro de cuyo rango cae un instante (justifica retardo o salida anticipada, RN-ASI-12). */
    public function permissionAt(Employee $employee, CarbonInterface $instant): ?PermissionRequest
    {
        return PermissionRequest::query()
            ->where('employee_id', $employee->id)->where('status', RequestStatus::Approved->value)
            ->where('start_at', '<=', $instant)->where('end_at', '>=', $instant)
            ->first();
    }

    /**
     * Justificación automática de un retardo o salida anticipada: vacación del día o permiso que incluye el instante.
     *
     * @return array{type: JustificationType, vacation_request_id: ?int, permission_request_id: ?int}|null
     */
    public function justificationFor(Employee $employee, string $workDate, CarbonInterface $instant): ?array
    {
        $vacation = $this->vacationOn($employee, $workDate);
        if ($vacation !== null) {
            return ['type' => JustificationType::Vacation, 'vacation_request_id' => $vacation->id, 'permission_request_id' => null];
        }

        $permission = $this->permissionAt($employee, $instant);
        if ($permission !== null) {
            return ['type' => JustificationType::Permission, 'vacation_request_id' => null, 'permission_request_id' => $permission->id];
        }

        return null;
    }
}
