<?php

declare(strict_types=1);

namespace App\Actions\Requests;

use App\Enums\RequestStatus;
use App\Exceptions\RequestRejected;
use App\Models\Employee;
use App\Models\User;
use App\Models\VacationBalance;
use App\Models\VacationBalanceMovement;
use App\Models\VacationRequest;
use App\Support\Audit;
use App\Support\CompanyTime;
use Illuminate\Support\Facades\DB;

/**
 * Autoriza, rechaza o cancela vacaciones (RF-VAC-04 a RF-VAC-07). Aprobar descuenta el saldo con un movimiento
 * `VACATION_USE` único por solicitud, bajo bloqueo, así que un doble clic no descuenta dos veces (CA-VAC-04).
 */
final class ReviewVacation
{
    public function __construct(private readonly ApplyCoverage $coverage) {}

    /** @throws RequestRejected */
    public function approve(User $reviewer, VacationRequest $request, ?string $comment): void
    {
        DB::transaction(function () use ($reviewer, $request, $comment): void {
            $fresh = $this->lockPending($request);
            $balance = $this->lockBalance($fresh);
            $days = (float) $fresh->requested_days;

            if ($balance === null || (float) $balance->days_available < $days) { // RN-VAC-02, CA-VAC-03
                throw new RequestRejected('Saldo insuficiente para aprobar: el empleado no tiene los días disponibles. El saldo no cambió.');
            }

            VacationBalanceMovement::create([
                'employee_id' => $fresh->employee_id,
                'vacation_balance_id' => $balance->id,
                'vacation_request_id' => $fresh->id,
                'movement_type' => 'VACATION_USE',
                'days_delta' => -$days,
                'description' => "Vacaciones del {$fresh->start_date->format('d/m/Y')} al {$fresh->end_date->format('d/m/Y')}",
                'created_by_user_id' => $reviewer->id,
            ]);
            $balance->update(['days_available' => round((float) $balance->days_available - $days, 2), 'updated_by_user_id' => $reviewer->id]);

            $fresh->update([
                'status' => RequestStatus::Approved->value,
                'reviewed_by_user_id' => $reviewer->id,
                'reviewed_at' => now(),
                'review_comment' => $this->clean($comment),
            ]);

            Audit::record('vacation.approved', $fresh, ['status' => 'PENDING'], ['status' => 'APPROVED', 'days' => $days], "Vacaciones #{$fresh->id} aprobadas");
            $this->coverage->forVacation($fresh, $reviewer);
        });
    }

    /** @throws RequestRejected */
    public function reject(User $reviewer, VacationRequest $request, string $comment): void
    {
        if (trim($comment) === '') {
            throw new RequestRejected('El comentario es obligatorio al rechazar.');
        }

        DB::transaction(function () use ($reviewer, $request, $comment): void {
            $fresh = $this->lockPending($request);
            $fresh->update([
                'status' => RequestStatus::Rejected->value,
                'reviewed_by_user_id' => $reviewer->id,
                'reviewed_at' => now(),
                'review_comment' => $this->clean($comment),
            ]);
            Audit::record('vacation.rejected', $fresh, ['status' => 'PENDING'], ['status' => 'REJECTED'], "Vacaciones #{$fresh->id} rechazadas");
        });
    }

    /**
     * RF-VAC-06: el empleado cancela una `PENDING`; el supervisor o administrador cancela una `APPROVED` que aún no
     * comienza, y se devuelven los días con un `REVERSAL`.
     *
     * @throws RequestRejected
     */
    public function cancel(User $actor, VacationRequest $request, bool $byOwner): void
    {
        DB::transaction(function () use ($actor, $request, $byOwner): void {
            $fresh = VacationRequest::query()->lockForUpdate()->findOrFail($request->id);

            if ($fresh->status === RequestStatus::Pending) {
                $fresh->update(['status' => RequestStatus::Cancelled->value]);
                Audit::record('vacation.cancelled', $fresh, ['status' => 'PENDING'], ['status' => 'CANCELLED'], "Vacaciones #{$fresh->id} canceladas");

                return;
            }

            if ($fresh->status !== RequestStatus::Approved) {
                throw new RequestRejected('Esta solicitud ya no se puede cancelar.');
            }
            if ($byOwner) {
                throw new RequestRejected('Solo puedes cancelar solicitudes pendientes. Pide a tu supervisor que cancele una aprobada.');
            }
            if ($fresh->start_date->toDateString() <= CompanyTime::now()->toDateString()) {
                throw new RequestRejected('Solo se pueden cancelar vacaciones aprobadas que aún no comienzan.');
            }

            $balance = $this->lockBalance($fresh);
            if ($balance === null) {
                throw new RequestRejected('No se encontró el saldo del año de esta solicitud.');
            }
            $days = (float) $fresh->requested_days;

            VacationBalanceMovement::create([
                'employee_id' => $fresh->employee_id,
                'vacation_balance_id' => $balance->id,
                'vacation_request_id' => $fresh->id,
                'movement_type' => 'REVERSAL',
                'days_delta' => $days,
                'description' => "Cancelación de vacaciones del {$fresh->start_date->format('d/m/Y')} al {$fresh->end_date->format('d/m/Y')}",
                'created_by_user_id' => $actor->id,
            ]);
            $balance->update(['days_available' => round((float) $balance->days_available + $days, 2), 'updated_by_user_id' => $actor->id]);
            $fresh->update(['status' => RequestStatus::Cancelled->value]);

            Audit::record('vacation.cancelled', $fresh, ['status' => 'APPROVED'], ['status' => 'CANCELLED', 'days_returned' => $days], "Vacaciones #{$fresh->id} canceladas; se devolvieron los días");
        });
    }

    private function lockPending(VacationRequest $request): VacationRequest
    {
        $fresh = VacationRequest::query()->lockForUpdate()->findOrFail($request->id);
        if ($fresh->status !== RequestStatus::Pending) { // doble clic o solicitud ya resuelta
            throw new RequestRejected('Esta solicitud ya fue resuelta.');
        }
        Employee::query()->whereKey($fresh->employee_id)->lockForUpdate()->firstOrFail();

        return $fresh;
    }

    private function lockBalance(VacationRequest $request): ?VacationBalance
    {
        return VacationBalance::query()->where('employee_id', $request->employee_id)
            ->where('period_year', (int) $request->start_date->format('Y'))->lockForUpdate()->first();
    }

    private function clean(?string $comment): ?string
    {
        return $comment !== null && trim($comment) !== '' ? mb_substr(trim($comment), 0, 500) : null;
    }
}
