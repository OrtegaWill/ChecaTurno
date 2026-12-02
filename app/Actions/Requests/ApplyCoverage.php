<?php

declare(strict_types=1);

namespace App\Actions\Requests;

use App\Enums\IncidentStatus;
use App\Enums\JustificationType;
use App\Models\AttendanceIncident;
use App\Models\PermissionRequest;
use App\Models\User;
use App\Models\VacationRequest;
use App\Support\Attendance\WorkdayPlan;
use App\Support\CompanyTime;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Al aprobar una vacación o un permiso, las incidencias abiertas que cubre pasan a `JUSTIFIED` con referencia a la
 * solicitud (RF-ASI-03, RF-VAC-07, RF-PER-04). Es la contraparte de `EvaluateDay`, que hace lo mismo con las incidencias
 * que nacen después de la aprobación.
 */
final class ApplyCoverage
{
    /** Tipos que una vacación o permiso puede justificar. */
    private const COVERABLE = ['ABSENCE', 'LATE', 'EARLY_EXIT'];

    /** @return int incidencias justificadas */
    public function forVacation(VacationRequest $request, User $reviewer): int
    {
        $incidents = $this->candidates($request->employee_id)
            ->whereDate('incident_date', '>=', $request->start_date->toDateString())
            ->whereDate('incident_date', '<=', $request->end_date->toDateString())
            ->get();

        foreach ($incidents as $incident) {
            $this->justify($incident, JustificationType::Vacation, $reviewer, "Justificada automáticamente por vacaciones aprobadas (solicitud #{$request->id}).", vacationId: $request->id);
        }

        return $incidents->count();
    }

    /** @return int incidencias justificadas */
    public function forPermission(PermissionRequest $request, User $reviewer): int
    {
        $from = CompanyTime::toLocal($request->start_at)->toDateString();
        $to = CompanyTime::toLocal($request->end_at)->toDateString();

        $incidents = $this->candidates($request->employee_id)
            ->whereDate('incident_date', '>=', $from)->whereDate('incident_date', '<=', $to)
            ->with(['type', 'employee'])->get()
            ->filter(fn (AttendanceIncident $incident) => $this->permissionCovers($request, $incident));

        foreach ($incidents as $incident) {
            $this->justify($incident, JustificationType::Permission, $reviewer, "Justificada automáticamente por un permiso aprobado (solicitud #{$request->id}).", permissionId: $request->id);
        }

        return $incidents->count();
    }

    /** @return Builder<AttendanceIncident> */
    private function candidates(int $employeeId): Builder
    {
        return AttendanceIncident::query()
            ->where('employee_id', $employeeId)->where('source', 'SYSTEM')->where('status', IncidentStatus::Open->value)
            ->whereHas('type', fn ($q) => $q->whereIn('code', self::COVERABLE));
    }

    /** Retardo y salida anticipada: la checada cae en el rango. Falta: el permiso cubre toda la jornada del día. */
    private function permissionCovers(PermissionRequest $request, AttendanceIncident $incident): bool
    {
        if ($incident->type->code === 'ABSENCE') {
            $plan = WorkdayPlan::for($incident->employee, $incident->incident_date->toDateString());

            return $plan->start !== null && $plan->end !== null
                && $request->start_at->lte(CarbonImmutable::instance($plan->start)) && $request->end_at->gte(CarbonImmutable::instance($plan->end));
        }

        $at = $incident->record?->recorded_at;

        return $at !== null && $request->start_at->lte($at) && $request->end_at->gte($at);
    }

    private function justify(AttendanceIncident $incident, JustificationType $type, User $reviewer, string $comment, ?int $vacationId = null, ?int $permissionId = null): void
    {
        $incident->update([
            'status' => IncidentStatus::Justified->value,
            'justification_type' => $type->value,
            'vacation_request_id' => $vacationId,
            'permission_request_id' => $permissionId,
            'reviewed_by_user_id' => $reviewer->id,
            'reviewed_at' => now(),
            'review_comment' => $comment,
        ]);
    }
}
