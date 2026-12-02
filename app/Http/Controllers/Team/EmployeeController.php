<?php

declare(strict_types=1);

namespace App\Http\Controllers\Team;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Support\CompanyTime;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Equipo del supervisor, solo lectura (RF-EMP-04, CA-ROL-02). Todo se consulta con `visibleTo`:
 * un empleado de otro supervisor responde 404, no 403, para no revelar que existe.
 */
final class EmployeeController extends Controller
{
    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q'));

        $employees = Employee::query()->visibleTo($request->user())
            ->with(['department', 'position'])
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w
                ->where('employee_code', ltrim($q, '0'))
                ->orWhere('first_name', 'like', "%{$q}%")->orWhere('last_name', 'like', "%{$q}%")))
            ->orderBy('last_name')->orderBy('first_name')->paginate(25)->withQueryString();

        return view('team.employees.index', ['employees' => $employees, 'q' => $q]);
    }

    public function show(Request $request, int $employee): View
    {
        $found = Employee::query()->visibleTo($request->user())
            ->with(['department', 'position', 'scheduleAssignments.schedule'])->findOrFail($employee);

        Gate::authorize('view', $found);

        return view('team.employees.show', [
            'employee' => $found,
            'currentSchedule' => $found->scheduleOn(CompanyTime::now()->toDateString()),
        ]);
    }
}
