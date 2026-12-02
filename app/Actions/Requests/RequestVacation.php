<?php

declare(strict_types=1);

namespace App\Actions\Requests;

use App\Enums\RequestStatus;
use App\Exceptions\RequestRejected;
use App\Models\Employee;
use App\Models\User;
use App\Models\VacationBalance;
use App\Models\VacationRequest;
use App\Support\Attendance\VacationDays;
use App\Support\Audit;
use App\Support\CompanyTime;
use Illuminate\Support\Facades\DB;

/**
 * El empleado solicita vacaciones (SPEC-07 §1.2). Los días los calcula el sistema; se valida fecha, traslape y saldo.
 */
final class RequestVacation
{
    /** @throws RequestRejected */
    public function handle(User $user, Employee $employee, string $start, string $end, ?string $reason): VacationRequest
    {
        if ($start < CompanyTime::now()->toDateString()) {
            throw new RequestRejected('Las vacaciones deben comenzar hoy o en una fecha futura.');
        }
        if ($end < $start) {
            throw new RequestRejected('La fecha final no puede ser anterior a la inicial.');
        }
        if (substr($start, 0, 4) !== substr($end, 0, 4)) {
            throw new RequestRejected('Una solicitud no puede abarcar dos años; haz una solicitud por cada año.');
        }

        $days = VacationDays::count($employee, $start, $end);
        if ($days < 1) {
            throw new RequestRejected('Ese rango no incluye ningún día laboral de tu horario (se excluyen descansos y festivos).');
        }

        return DB::transaction(function () use ($user, $employee, $start, $end, $reason, $days): VacationRequest {
            // Se serializa por empleado para que dos solicitudes simultáneas no se traslapen.
            Employee::query()->whereKey($employee->id)->lockForUpdate()->firstOrFail();

            $overlap = VacationRequest::query()->where('employee_id', $employee->id)
                ->whereIn('status', [RequestStatus::Pending->value, RequestStatus::Approved->value])
                ->whereDate('start_date', '<=', $end)->whereDate('end_date', '>=', $start)->exists();
            if ($overlap) { // CA-VAC-07
                throw new RequestRejected('Ya tienes otra solicitud de vacaciones pendiente o aprobada que se traslapa con esas fechas.');
            }

            $balance = (float) VacationBalance::query()->where('employee_id', $employee->id)->where('period_year', (int) substr($start, 0, 4))->value('days_available');
            if ($balance < $days) {
                throw new RequestRejected("Saldo insuficiente: solicitas {$days} día(s) y tienes ".self::fmt($balance).' disponible(s) en ese año.');
            }

            $request = VacationRequest::create([
                'employee_id' => $employee->id,
                'start_date' => $start,
                'end_date' => $end,
                'requested_days' => $days,
                'reason' => $reason !== null && trim($reason) !== '' ? mb_substr(trim($reason), 0, 500) : null,
                'status' => RequestStatus::Pending->value,
                'requested_at' => now(),
            ]);

            Audit::record('vacation.requested', $request, null, ['start' => $start, 'end' => $end, 'days' => $days], "Vacaciones solicitadas por el empleado #{$employee->id} (usuario #{$user->id})");

            return $request;
        });
    }

    public static function fmt(float $days): string
    {
        return rtrim(rtrim(number_format($days, 2, '.', ''), '0'), '.') ?: '0';
    }
}
