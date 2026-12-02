<?php

declare(strict_types=1);

namespace App\Support\Attendance;

use App\Models\Employee;

/**
 * ¿Una vacación o permiso aprobado cubre este día? (RN-ASI-11). Las solicitudes llegan en la Fase 6;
 * hasta entonces ningún día está cubierto. Se resuelve por el contenedor para sustituirla allí y en pruebas.
 */
class DayCoverage
{
    public function covers(Employee $employee, string $workDate): bool
    {
        return false;
    }
}
