<?php

declare(strict_types=1);

namespace App\Actions\Incidents;

use App\Exceptions\RequestRejected;
use App\Models\AttendanceIncident;
use App\Models\Employee;
use App\Models\IncidentType;
use App\Models\User;
use App\Support\Audit;
use App\Support\CompanyTime;

/** Incidencia manual de un supervisor o administrador, con descripción (RF-INC-03). */
final class CreateManualIncident
{
    /** @throws RequestRejected */
    public function handle(User $author, Employee $employee, int $incidentTypeId, string $date, string $description): AttendanceIncident
    {
        $type = IncidentType::query()->where('is_active', true)->where('is_system_generated', false)->find($incidentTypeId);
        if ($type === null) {
            throw new RequestRejected('Elige un tipo de incidencia manual.');
        }
        if ($date > CompanyTime::now()->toDateString()) {
            throw new RequestRejected('La fecha de la incidencia no puede ser futura.');
        }
        $description = trim($description);
        if ($description === '') {
            throw new RequestRejected('La descripción es obligatoria.');
        }

        $incident = AttendanceIncident::create([
            'employee_id' => $employee->id,
            'incident_type_id' => $type->id,
            'incident_date' => $date,
            'source' => 'MANUAL',
            'auto_key' => null,
            'description' => mb_substr($description, 0, 1000),
            'status' => 'OPEN',
            'created_by_user_id' => $author->id,
        ]);

        Audit::record('incident.created', $incident, null, ['employee_id' => $employee->id, 'type' => $type->code, 'date' => $date], "Incidencia manual #{$incident->id} capturada");

        return $incident;
    }
}
