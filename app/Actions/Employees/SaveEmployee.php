<?php

declare(strict_types=1);

namespace App\Actions\Employees;

use App\Enums\EmployeeStatus;
use App\Enums\RoleName;
use App\Models\Employee;
use App\Models\Role;
use App\Models\User;
use App\Support\Audit;
use App\Support\Nip;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Alta y edición de empleados (RF-EMP-01..05, RN-ROL-06). Todo en una transacción con auditoría.
 * El NIP nunca se audita ni se registra: solo se devuelve en texto una vez, al crear.
 */
final class SaveEmployee
{
    /**
     * Crea el empleado. Devuelve el empleado y su NIP inicial en texto (se muestra una sola vez).
     *
     * @param  array<string, mixed>  $data
     * @param  array{email: string, role: string, password: string}|null  $account
     * @return array{0: Employee, 1: string}
     */
    public function create(array $data, ?array $account = null): array
    {
        return DB::transaction(function () use ($data, $account): array {
            $this->guardSupervisor(null, $data['supervisor_id'] ?? null);
            $status = EmployeeStatus::from($data['status'] ?? EmployeeStatus::Active->value);
            $data['termination_date'] = $status === EmployeeStatus::Terminated ? ($data['termination_date'] ?? null) : null;

            $nip = Nip::generate();
            $employee = new Employee($data);
            $employee->forceFill(['nip_hash' => Hash::make($nip), 'nip_must_change' => true])->save();

            if ($account !== null) {
                $this->createAccount($employee, $account);
            }

            Audit::record('employee.created', $employee, null, $this->snapshot($employee));

            return [$employee, $nip];
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array{email: string, role: string, password: string}|null  $account  alta de cuenta si aún no tiene
     */
    public function update(Employee $employee, array $data, ?array $account = null): Employee
    {
        return DB::transaction(function () use ($employee, $data, $account): Employee {
            $employee = Employee::query()->lockForUpdate()->findOrFail($employee->id);
            $old = $this->snapshot($employee);

            // CA-EMP-02: el número no cambia si ya hay checadas.
            if (isset($data['employee_code']) && $data['employee_code'] !== $employee->employee_code && $employee->hasPunches()) {
                throw ValidationException::withMessages([
                    'employee_code' => 'El número de empleado no se puede cambiar: ya tiene checadas.',
                ]);
            }

            $this->guardSupervisor($employee, $data['supervisor_id'] ?? null);

            $oldStatus = $employee->status;
            $newStatus = EmployeeStatus::from($data['status']);
            $data['termination_date'] = $newStatus === EmployeeStatus::Terminated ? ($data['termination_date'] ?? null) : null;

            $employee->fill($data)->save();
            $this->applyStatusEffects($employee, $oldStatus, $newStatus);

            if ($account !== null && $employee->user === null) {
                $this->createAccount($employee, $account);
            }

            $new = $this->snapshot($employee->refresh());
            if ($old !== $new) {
                Audit::record($oldStatus !== $newStatus ? 'employee.status_changed' : 'employee.updated', $employee, $old, $new);
            }

            return $employee;
        });
    }

    /** RF-EMP-05 / RN-ROL-06: la baja cierra su horario y bloquea el acceso; reactivar es explícito. */
    private function applyStatusEffects(Employee $employee, EmployeeStatus $old, EmployeeStatus $new): void
    {
        if ($old === $new) {
            return;
        }

        $user = $employee->user;

        if ($new === EmployeeStatus::Terminated) {
            $employee->scheduleAssignments()->whereNull('effective_to')
                ->update(['effective_to' => $employee->termination_date?->toDateString()]);
            $employee->scheduleAssignments()->where('effective_from', '>', $employee->termination_date?->toDateString())->delete();
            if ($user !== null && ! $user->hasRole(RoleName::Admin)) {
                $user->forceFill(['is_active' => false])->save();
            }
        } elseif ($old === EmployeeStatus::Terminated && $new === EmployeeStatus::Active && $user !== null) {
            $user->forceFill(['is_active' => true])->save();
        }
    }

    /**
     * RN: supervisor = empleado activo con rol Supervisor; no uno mismo ni ciclos.
     */
    private function guardSupervisor(?Employee $employee, mixed $supervisorId): void
    {
        if ($supervisorId === null || $supervisorId === '') {
            return;
        }

        $supervisor = Employee::query()->with('user.role')->find($supervisorId);
        $fail = fn (string $msg) => throw ValidationException::withMessages(['supervisor_id' => $msg]);

        if ($supervisor === null) {
            $fail('El supervisor seleccionado no existe.');
        }
        if ($employee !== null && $supervisor->id === $employee->id) {
            $fail('Un empleado no puede ser su propio supervisor.');
        }
        if ($supervisor->user?->role->name !== RoleName::Supervisor->value || $supervisor->status !== EmployeeStatus::Active) {
            $fail('El supervisor debe ser un empleado activo con rol Supervisor.');
        }

        // Ciclo: subir por la cadena del supervisor y ver si aparece el empleado.
        $visited = [];
        for ($cursor = $supervisor; $cursor !== null && ! in_array($cursor->id, $visited, true); $cursor = $cursor->supervisor) {
            if ($employee !== null && $cursor->id === $employee->id) {
                $fail('La asignación crearía un ciclo de supervisión.');
            }
            $visited[] = $cursor->id;
        }
    }

    /** @param  array{email: string, role: string, password: string}  $account */
    private function createAccount(Employee $employee, array $account): void
    {
        $role = Role::where('name', $account['role'])->firstOrFail();
        $user = User::create([
            'name' => $employee->fullName(),
            'email' => $account['email'],
            'password' => $account['password'],
            'role_id' => $role->id,
            'employee_id' => $employee->id,
            'is_active' => $employee->status !== EmployeeStatus::Terminated,
        ]);

        Audit::record('user.created', $user, null, ['name' => $user->name, 'email' => $user->email, 'role' => $role->name, 'employee_id' => $employee->id]);
    }

    /** @return array<string, mixed> */
    private function snapshot(Employee $employee): array
    {
        return [
            'employee_code' => $employee->employee_code,
            'name' => $employee->fullName(),
            'contact_email' => $employee->contact_email,
            'phone' => $employee->phone,
            'department_id' => $employee->department_id,
            'position_id' => $employee->position_id,
            'supervisor_id' => $employee->supervisor_id,
            'hire_date' => $employee->hire_date->toDateString(),
            'termination_date' => $employee->termination_date?->toDateString(),
            'status' => $employee->status->value,
        ];
    }
}
