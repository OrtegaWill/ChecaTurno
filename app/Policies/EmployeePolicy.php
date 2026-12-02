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
        if ($user->permissionScope('requests.review') === 'all') {
            return true;
        }

        return $user->permissionScope('requests.review') === 'team'
            && $this->view($user, $employee)
            && $employee->id !== $user->employee_id;
    }
}
