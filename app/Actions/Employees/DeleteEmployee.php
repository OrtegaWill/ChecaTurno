<?php

declare(strict_types=1);

namespace App\Actions\Employees;

use App\Models\Employee;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** RF-EMP-02 / CA-EMP-02: solo se borra una ficha capturada por error, sin ningún historial. */
final class DeleteEmployee
{
    public function handle(Employee $employee): void
    {
        DB::transaction(function () use ($employee): void {
            if ($employee->hasPunches() || $employee->scheduleAssignments()->exists() || $employee->team()->exists()) {
                throw ValidationException::withMessages([
                    'employee' => 'El empleado tiene historial y no se puede eliminar. Regístrale la baja.',
                ]);
            }

            Audit::record('employee.deleted', $employee, ['employee_code' => $employee->employee_code, 'name' => $employee->fullName()]);
            $employee->user?->forceFill(['employee_id' => null, 'is_active' => false])->save();
            $employee->delete();
        });
    }
}
