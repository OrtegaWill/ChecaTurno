<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\Requests\AdjustVacationBalance;
use App\Enums\EmployeeStatus;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\VacationBalance;
use App\Models\VacationBalanceMovement;
use App\Support\CompanyTime;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** El administrador captura y ajusta los saldos anuales de vacaciones (RF-VAC-01, RF-VAC-02). */
final class VacationBalanceController extends Controller
{
    public function index(Request $request): View
    {
        $year = (int) $request->query('anio', CompanyTime::now()->year);

        $employees = Employee::query()->where('status', EmployeeStatus::Active->value)->orderBy('last_name')->orderBy('first_name')->get();
        $balances = VacationBalance::query()->where('period_year', $year)->pluck('days_available', 'employee_id');

        return view('admin.balances.index', ['employees' => $employees, 'balances' => $balances, 'year' => $year]);
    }

    public function show(Request $request, int $employee): View
    {
        $found = Employee::query()->findOrFail($employee);
        $year = (int) $request->query('anio', CompanyTime::now()->year);
        $balance = VacationBalance::query()->where('employee_id', $found->id)->where('period_year', $year)->first();

        return view('admin.balances.show', [
            'employee' => $found,
            'year' => $year,
            'balance' => $balance,
            'movements' => $balance === null ? collect() : VacationBalanceMovement::query()->with('creator')->where('vacation_balance_id', $balance->id)->latest('id')->get(),
        ]);
    }

    public function adjust(Request $request, int $employee, AdjustVacationBalance $action): RedirectResponse
    {
        $found = Employee::query()->findOrFail($employee);
        $data = $request->validate([
            'year' => ['required', 'integer', 'between:2000,2100'],
            'kind' => ['required', 'in:credit,debit'],
            'days' => ['required', 'numeric', 'gt:0', 'max:365'],
            'description' => ['required', 'string', 'max:500'],
        ]);

        return $this->attempt(fn () => $action->handle($request->user(), $found, (int) $data['year'], $data['kind'] === 'credit', (float) $data['days'], $data['description']), 'Saldo actualizado.');
    }
}
