<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employee;

use App\Actions\Requests\RequestVacation;
use App\Actions\Requests\ReviewVacation;
use App\Http\Controllers\Controller;
use App\Models\VacationBalance;
use App\Models\VacationBalanceMovement;
use App\Models\VacationRequest;
use App\Support\CompanyTime;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Mis vacaciones: saldo, historial de movimientos y solicitudes propias (RF-VAC-03, SPEC-07 §1.2). */
final class VacationController extends Controller
{
    public function index(Request $request): View
    {
        $employee = $this->ownEmployee($request);
        $year = CompanyTime::now()->year;

        return view('me.vacations', [
            'employee' => $employee,
            'year' => $year,
            'balance' => VacationBalance::query()->where('employee_id', $employee->id)->where('period_year', $year)->first(),
            'movements' => VacationBalanceMovement::query()->where('employee_id', $employee->id)->latest('id')->limit(30)->get(),
            'requests' => VacationRequest::query()->where('employee_id', $employee->id)->latest('id')->limit(30)->get(),
            'today' => CompanyTime::now()->toDateString(),
        ]);
    }

    public function store(Request $request, RequestVacation $action): RedirectResponse
    {
        $employee = $this->ownEmployee($request);
        $data = $request->validate([
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        return $this->attempt(fn () => $action->handle($request->user(), $employee, $data['start_date'], $data['end_date'], $data['reason'] ?? null), 'Solicitud enviada. Tu supervisor la revisará.');
    }

    public function cancel(Request $request, int $vacation, ReviewVacation $review): RedirectResponse
    {
        $employee = $this->ownEmployee($request);
        $found = VacationRequest::query()->where('employee_id', $employee->id)->findOrFail($vacation); // CA-PER-02: solo las propias

        return $this->attempt(fn () => $review->cancel($request->user(), $found, true), 'Solicitud cancelada.');
    }
}
