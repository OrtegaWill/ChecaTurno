<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Employee;
use App\Models\User;

/** Alcance de equipo del supervisor (SPEC-01: CA-ROL-02 y CA-ROL-03). */
final class EmployeePolicy
{
    public function view(User $user, Employee $employee): bool
    {
        return match ($user->permissionScope('employees.view')) {
            'all' => true,
            'team' => $user->employee_id !== null && $employee->supervisor_id === $user->employee_id,
            default => false,
        };
    }

    public function manage(User $user, Employee $employee): bool
    {
        return $user->hasPermission('employees.manage');
    }

    /**
     * Autorizar solicitudes o incidencias de un empleado (Fase 6): dentro del alcance y nunca las propias,
     * salvo el administrador (CA-ROL-03: las del supervisor las autoriza el administrador).
     */
    public function review(User $user, Employee $employee): bool
    {
        return $this->within($user, 'requests.review', $employee, false);
    }

    /** Ver incidencias, solicitudes y asistencia de un empleado (incidents.view): propias, de su equipo o todas. */
    public function viewAttendance(User $user, Employee $employee): bool
    {
        return $this->within($user, 'incidents.view', $employee, true);
    }

    /** RF-INC-01: justificar o rechazar incidencias; un supervisor no revisa las propias (RN-ROL-02). */
    public function reviewIncident(User $user, Employee $employee): bool
    {
        return $this->within($user, 'incidents.review', $employee, false);
    }

    /** RF-INC-03: capturar incidencias manuales. */
    public function createIncident(User $user, Employee $employee): bool
    {
        return $this->within($user, 'incidents.create', $employee, false);
    }

    /** RN-COR-02: el supervisor propone correcciones de su equipo; el administrador, de cualquiera. */
    public function proposeCorrection(User $user, Employee $employee): bool
    {
        return $this->within($user, 'corrections.propose', $employee, false);
    }

    /** Alcance de un permiso: todos, su equipo (con o sin él mismo) o solo él mismo. */
    private function within(User $user, string $permission, Employee $employee, bool $includeSelf): bool
    {
        if (! $user->is_active) {
            return false;
        }

        $own = $user->employee_id !== null && $employee->id === $user->employee_id;
        $inTeam = $employee->supervisor_id !== null && $employee->supervisor_id === $user->employee_id;

        return match ($user->permissionScope($permission)) {
            'all' => true,
            'team' => $inTeam || ($includeSelf && $own),
            'own' => $includeSelf && $own,
            default => false,
        };
    }
}
