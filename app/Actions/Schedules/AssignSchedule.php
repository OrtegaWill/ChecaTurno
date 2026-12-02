<?php

declare(strict_types=1);

namespace App\Actions\Schedules;

use App\Models\Employee;
use App\Models\EmployeeScheduleAssignment;
use App\Models\WorkSchedule;
use App\Support\Audit;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** RF-HOR-03: asignaciones sin traslape, validadas en transacción con bloqueo del empleado. */
final class AssignSchedule
{
    public function assign(Employee $employee, WorkSchedule $schedule, string $from, ?string $to): EmployeeScheduleAssignment
    {
        return DB::transaction(function () use ($employee, $schedule, $from, $to): EmployeeScheduleAssignment {
            Employee::query()->whereKey($employee->id)->lockForUpdate()->firstOrFail();

            if (! $schedule->is_active) {
                throw ValidationException::withMessages(['schedule_id' => 'El horario seleccionado está inactivo.']);
            }

            $overlap = EmployeeScheduleAssignment::query()
                ->where('employee_id', $employee->id)
                ->whereDate('effective_from', '<=', $to ?? '9999-12-31')
                ->where(fn ($q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $from))
                ->first();

            if ($overlap !== null) {
                throw ValidationException::withMessages([
                    'effective_from' => 'Las fechas se traslapan con otra asignación del empleado ('
                        .$overlap->effective_from->format('d/m/Y').' a '.($overlap->effective_to?->format('d/m/Y') ?? 'sin fin')
                        .'). Cierra la vigente primero.',
                ]);
            }

            $assignment = EmployeeScheduleAssignment::create([
                'employee_id' => $employee->id,
                'schedule_id' => $schedule->id,
                'effective_from' => $from,
                'effective_to' => $to,
                'assigned_by_user_id' => Auth::id(),
            ]);

            Audit::record('schedule.assigned', $employee, null, ['schedule' => $schedule->name, 'from' => $from, 'to' => $to]);

            return $assignment;
        });
    }

    /** "Cambiar de horario es cerrar la asignación vigente y crear otra." */
    public function close(EmployeeScheduleAssignment $assignment, string $to): void
    {
        DB::transaction(function () use ($assignment, $to): void {
            if ($to < $assignment->effective_from->toDateString()) {
                throw ValidationException::withMessages(['effective_to' => 'La fecha de fin no puede ser anterior al inicio.']);
            }

            $old = ['to' => $assignment->effective_to?->toDateString()];
            $assignment->forceFill(['effective_to' => $to])->save();
            Audit::record('schedule.assignment_closed', $assignment->employee, $old, ['to' => $to]);
        });
    }
}
