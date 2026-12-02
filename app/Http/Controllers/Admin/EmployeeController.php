<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\Employees\DeleteEmployee;
use App\Actions\Employees\ManageNip;
use App\Actions\Employees\SaveEmployee;
use App\Enums\EmployeeStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\EmployeeRequest;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Position;
use App\Models\WorkSchedule;
use App\Support\CompanyTime;
use App\Support\EmployeeCode;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/** Empleados (SPEC-03 §1, permiso employees.manage). */
final class EmployeeController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:ACTIVE,INACTIVE,TERMINATED'],
            'department_id' => ['nullable', 'integer'],
            'supervisor_id' => ['nullable', 'integer'],
        ]);

        $employees = Employee::query()->visibleTo($request->user())
            ->with(['department', 'position', 'supervisor'])
            ->when($filters['q'] ?? null, function ($q, string $term): void {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';
                $q->where(fn ($w) => $w->where('employee_code', ltrim($term, '0'))
                    ->orWhere('first_name', 'like', $like)->orWhere('last_name', 'like', $like)->orWhere('second_last_name', 'like', $like));
            })
            ->when($filters['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($filters['department_id'] ?? null, fn ($q, $v) => $q->where('department_id', $v))
            ->when($filters['supervisor_id'] ?? null, fn ($q, $v) => $q->where('supervisor_id', $v))
            ->orderBy('last_name')->orderBy('first_name')
            ->paginate(25)->withQueryString();

        return view('admin.employees.index', [
            'employees' => $employees,
            'filters' => $filters,
            'departments' => Department::orderBy('name')->get(),
            'supervisors' => $this->supervisorOptions(null),
            'routePrefix' => 'admin.employees',
        ]);
    }

    public function create(): View
    {
        return view('admin.employees.create', $this->formData(new Employee(['employee_code' => EmployeeCode::next(), 'hire_date' => CompanyTime::now()])));
    }

    public function store(EmployeeRequest $request, SaveEmployee $action): RedirectResponse
    {
        [$employee, $nip] = $action->create($request->employeeData(), $request->accountData());

        return redirect()->route('admin.employees.show', $employee)
            ->with('status', 'Empleado registrado.')
            ->with('nip_once', $nip);
    }

    public function show(Employee $employee): View
    {
        $employee->load(['department', 'position', 'supervisor', 'user.role', 'scheduleAssignments.schedule', 'team']);

        return view('admin.employees.show', [
            'employee' => $employee,
            'schedules' => WorkSchedule::where('is_active', true)->orderBy('name')->get(),
            'currentSchedule' => $employee->scheduleOn(CompanyTime::now()->toDateString()),
            'today' => CompanyTime::now()->toDateString(),
        ]);
    }

    public function edit(Employee $employee): View
    {
        return view('admin.employees.edit', $this->formData($employee->load('user.role')) + ['codeLocked' => $employee->hasPunches()]);
    }

    public function update(EmployeeRequest $request, Employee $employee, SaveEmployee $action): RedirectResponse
    {
        $action->update($employee, $request->employeeData(), $request->accountData());

        return redirect()->route('admin.employees.show', $employee)->with('status', 'Empleado actualizado.');
    }

    public function destroy(Employee $employee, DeleteEmployee $action): RedirectResponse
    {
        $action->handle($employee);

        return redirect()->route('admin.employees.index')->with('status', 'Empleado eliminado.');
    }

    /** RN-NIP-02: se muestra una sola vez (flash de una solicitud). */
    public function resetNip(Employee $employee, ManageNip $action): RedirectResponse
    {
        return redirect()->route('admin.employees.show', $employee)
            ->with('status', 'NIP restablecido. Entrégalo al empleado: no se volverá a mostrar.')
            ->with('nip_once', $action->reset($employee));
    }

    public function unlockNip(Employee $employee, ManageNip $action): RedirectResponse
    {
        $action->unlock($employee);

        return redirect()->route('admin.employees.show', $employee)->with('status', 'NIP desbloqueado.');
    }

    /** @return array<string, mixed> */
    private function formData(Employee $employee): array
    {
        return [
            'employee' => $employee,
            'departments' => Department::where('is_active', true)->orWhere('id', $employee->department_id)->orderBy('name')->get(),
            'positions' => Position::where('is_active', true)->orWhere('id', $employee->position_id)->orderBy('name')->get(),
            'supervisors' => $this->supervisorOptions($employee->exists ? $employee : null),
            'statuses' => EmployeeStatus::cases(),
            'nipLength' => Settings::get('nip_length', 6),
        ];
    }

    /**
     * Solo empleados activos con cuenta de rol Supervisor (y no el propio empleado).
     *
     * @return Collection<int, Employee>
     */
    private function supervisorOptions(?Employee $except): Collection
    {
        return Employee::query()
            ->where('status', EmployeeStatus::Active->value)
            ->whereHas('user.role', fn ($q) => $q->where('name', 'SUPERVISOR'))
            ->when($except, fn ($q) => $q->whereKeyNot($except->id))
            ->orderBy('last_name')->orderBy('first_name')->get();
    }
}
