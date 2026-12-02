<?php

declare(strict_types=1);

namespace App\Actions\Requests;

use App\Exceptions\RequestRejected;
use App\Models\Employee;
use App\Models\User;
use App\Models\VacationBalance;
use App\Models\VacationBalanceMovement;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;

/**
 * El administrador abona o carga días al saldo anual de un empleado (RF-VAC-01). Todo cambio deja un movimiento
 * con descripción obligatoria (RF-VAC-02); el saldo nunca queda negativo (RN-VAC-02).
 */
final class AdjustVacationBalance
{
    /** @throws RequestRejected */
    public function handle(User $admin, Employee $employee, int $year, bool $credit, float $days, string $description): VacationBalanceMovement
    {
        $days = round($days, 2);
        if ($days <= 0) {
            throw new RequestRejected('Los días deben ser mayores que cero.');
        }
        $description = trim($description);
        if ($description === '') {
            throw new RequestRejected('La descripción es obligatoria.');
        }

        return DB::transaction(function () use ($admin, $employee, $year, $credit, $days, $description): VacationBalanceMovement {
            Employee::query()->whereKey($employee->id)->lockForUpdate()->firstOrFail();
            $balance = VacationBalance::query()->where('employee_id', $employee->id)->where('period_year', $year)->lockForUpdate()->first()
                ?? VacationBalance::create(['employee_id' => $employee->id, 'period_year' => $year, 'days_available' => 0, 'updated_by_user_id' => $admin->id]);

            $delta = $credit ? $days : -$days;
            $new = round((float) $balance->days_available + $delta, 2);
            if ($new < 0) {
                throw new RequestRejected('El cargo dejaría el saldo negativo; no se permite.');
            }

            $movement = VacationBalanceMovement::create([
                'employee_id' => $employee->id,
                'vacation_balance_id' => $balance->id,
                'movement_type' => $credit ? 'ADMIN_CREDIT' : 'ADMIN_DEBIT',
                'days_delta' => $delta,
                'description' => mb_substr($description, 0, 500),
                'created_by_user_id' => $admin->id,
            ]);
            $balance->update(['days_available' => $new, 'updated_by_user_id' => $admin->id]);

            Audit::record('vacation.balance_adjusted', $balance, ['days_available' => (float) $balance->getOriginal('days_available')], ['days_available' => $new], "Saldo {$year} del empleado #{$employee->id}: {$delta} día(s)");

            return $movement;
        });
    }
}
