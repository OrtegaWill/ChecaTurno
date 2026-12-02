<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\Schedules\AssignSchedule;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\EmployeeScheduleAssignment;
use App\Models\WorkSchedule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Asignación de horarios a un empleado (RF-HOR-03, permiso schedules.manage). */
final class AssignmentController extends Controller
{
    public function store(Request $request, Employee $employee, AssignSchedule $action): RedirectResponse
    {
        $data = $request->validate([
            'schedule_id' => ['required', 'exists:work_schedules,id'],
            'effective_from' => ['required', 'date'],
            'effective_to' => ['nullable', 'date', 'after_or_equal:effective_from'],
        ]);

        $action->assign($employee, WorkSchedule::findOrFail($data['schedule_id']), $data['effective_from'], $data['effective_to'] ?? null);

        return redirect()->route('admin.employees.show', $employee)->with('status', 'Horario asignado.');
    }

    public function close(Request $request, Employee $employee, EmployeeScheduleAssignment $assignment, AssignSchedule $action): RedirectResponse
    {
        abort_unless($assignment->employee_id === $employee->id, 404);
        $data = $request->validate(['effective_to' => ['required', 'date']]);

        $action->close($assignment, $data['effective_to']);

        return redirect()->route('admin.employees.show', $employee)->with('status', 'Asignación cerrada.');
    }
}
