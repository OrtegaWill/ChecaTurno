<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employee;

use App\Enums\IncidentStatus;
use App\Enums\RequestStatus;
use App\Http\Controllers\Controller;
use App\Models\AttendanceIncident;
use App\Models\PermissionRequest;
use App\Models\VacationBalance;
use App\Models\VacationRequest;
use App\Support\CompanyTime;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Portal del empleado: mis incidencias abiertas, mi saldo y mis solicitudes (RF-INC-04, RF-VAC-03). */
final class HomeController extends Controller
{
    public function __invoke(Request $request): View
    {
        $employee = $request->user()->employee;
        if ($employee === null) {
            return view('employee.home', ['employee' => null]);
        }

        return view('employee.home', [
            'employee' => $employee,
            'year' => CompanyTime::now()->year,
            'balance' => VacationBalance::query()->where('employee_id', $employee->id)->where('period_year', CompanyTime::now()->year)->first(),
            'incidents' => AttendanceIncident::query()->with('type')->where('employee_id', $employee->id)->whereIn('status', [IncidentStatus::Open->value, IncidentStatus::Rejected->value])->latest('incident_date')->limit(10)->get(),
            'pendingVacations' => VacationRequest::query()->where('employee_id', $employee->id)->where('status', RequestStatus::Pending->value)->count(),
            'pendingPermissions' => PermissionRequest::query()->where('employee_id', $employee->id)->where('status', RequestStatus::Pending->value)->count(),
        ]);
    }
}
