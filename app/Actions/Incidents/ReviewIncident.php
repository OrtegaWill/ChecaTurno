<?php

declare(strict_types=1);

namespace App\Actions\Incidents;

use App\Enums\IncidentStatus;
use App\Enums\JustificationType;
use App\Exceptions\RequestRejected;
use App\Models\AttendanceIncident;
use App\Models\User;
use App\Support\Attendance\DayCoverage;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;

/**
 * Justifica o rechaza una incidencia (RF-INC-01, RF-INC-02). El comentario es obligatorio; una incidencia
 * justificada guarda el motivo y quién la revisó. Solo se revisan las abiertas.
 */
final class ReviewIncident
{
    public function __construct(private readonly DayCoverage $coverage) {}

    /** @throws RequestRejected */
    public function justify(User $reviewer, AttendanceIncident $incident, JustificationType $type, string $comment): void
    {
        $comment = $this->comment($comment);

        DB::transaction(function () use ($reviewer, $incident, $type, $comment): void {
            $fresh = $this->lockOpen($incident);

            // Si hay una vacación o permiso aprobado que respalda el motivo, se enlaza (RF-ASI-03).
            $vacationId = $type === JustificationType::Vacation
                ? $this->coverage->vacationOn($fresh->employee, $fresh->incident_date->toDateString())?->id : null;
            $permissionId = $type === JustificationType::Permission
                ? $this->coverage->permissionCovering($fresh->employee, $fresh->incident_date->toDateString())?->id : null;

            $fresh->update([
                'status' => IncidentStatus::Justified->value,
                'justification_type' => $type->value,
                'vacation_request_id' => $vacationId,
                'permission_request_id' => $permissionId,
                'reviewed_by_user_id' => $reviewer->id,
                'reviewed_at' => now(),
                'review_comment' => $comment,
            ]);

            Audit::record('incident.justified', $fresh, ['status' => 'OPEN'], ['status' => 'JUSTIFIED', 'justification_type' => $type->value], "Incidencia #{$fresh->id} justificada ({$type->value})");
        });
    }

    /** @throws RequestRejected */
    public function reject(User $reviewer, AttendanceIncident $incident, string $comment): void
    {
        $comment = $this->comment($comment);

        DB::transaction(function () use ($reviewer, $incident, $comment): void {
            $fresh = $this->lockOpen($incident);

            $fresh->update([
                'status' => IncidentStatus::Rejected->value,
                'reviewed_by_user_id' => $reviewer->id,
                'reviewed_at' => now(),
                'review_comment' => $comment,
            ]);

            Audit::record('incident.rejected', $fresh, ['status' => 'OPEN'], ['status' => 'REJECTED'], "Justificación de la incidencia #{$fresh->id} rechazada");
        });
    }

    private function comment(string $comment): string
    {
        $comment = trim($comment);
        if ($comment === '') {
            throw new RequestRejected('El comentario es obligatorio.');
        }

        return mb_substr($comment, 0, 500);
    }

    private function lockOpen(AttendanceIncident $incident): AttendanceIncident
    {
        $fresh = AttendanceIncident::query()->with('employee')->lockForUpdate()->findOrFail($incident->id);
        if ($fresh->status !== IncidentStatus::Open) {
            throw new RequestRejected('Esta incidencia ya fue revisada.');
        }

        return $fresh;
    }
}
