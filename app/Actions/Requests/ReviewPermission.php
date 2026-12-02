<?php

declare(strict_types=1);

namespace App\Actions\Requests;

use App\Enums\RequestStatus;
use App\Exceptions\RequestRejected;
use App\Models\Employee;
use App\Models\PermissionRequest;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;

/** Autoriza, rechaza o cancela permisos (RF-PER-03, RF-PER-04). Aprobar justifica las incidencias que cubre. */
final class ReviewPermission
{
    public function __construct(private readonly ApplyCoverage $coverage) {}

    /** @throws RequestRejected */
    public function approve(User $reviewer, PermissionRequest $request, ?string $comment): void
    {
        DB::transaction(function () use ($reviewer, $request, $comment): void {
            $fresh = $this->lockPending($request);

            if (RequestPermission::overlapsApproved($fresh->employee_id, $fresh->start_at->toImmutable(), $fresh->end_at->toImmutable(), $fresh->id)) {
                throw new RequestRejected('El rango se traslapa con un permiso o unas vacaciones ya aprobados.');
            }

            $fresh->update([
                'status' => RequestStatus::Approved->value,
                'reviewed_by_user_id' => $reviewer->id,
                'reviewed_at' => now(),
                'review_comment' => $this->clean($comment),
            ]);

            Audit::record('permission.approved', $fresh, ['status' => 'PENDING'], ['status' => 'APPROVED'], "Permiso #{$fresh->id} aprobado");
            $this->coverage->forPermission($fresh, $reviewer);
        });
    }

    /** @throws RequestRejected */
    public function reject(User $reviewer, PermissionRequest $request, string $comment): void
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
            Audit::record('permission.rejected', $fresh, ['status' => 'PENDING'], ['status' => 'REJECTED'], "Permiso #{$fresh->id} rechazado");
        });
    }

    /** El empleado cancela un permiso pendiente (RF-VAC-06 aplicado a permisos). @throws RequestRejected */
    public function cancel(User $actor, PermissionRequest $request): void
    {
        DB::transaction(function () use ($actor, $request): void {
            $fresh = $this->lockPending($request);
            $fresh->update(['status' => RequestStatus::Cancelled->value]);
            Audit::record('permission.cancelled', $fresh, ['status' => 'PENDING'], ['status' => 'CANCELLED'], "Permiso #{$fresh->id} cancelado por el usuario #{$actor->id}");
        });
    }

    private function lockPending(PermissionRequest $request): PermissionRequest
    {
        $fresh = PermissionRequest::query()->lockForUpdate()->findOrFail($request->id);
        if ($fresh->status !== RequestStatus::Pending) {
            throw new RequestRejected('Esta solicitud ya fue resuelta.');
        }
        Employee::query()->whereKey($fresh->employee_id)->lockForUpdate()->firstOrFail();

        return $fresh;
    }

    private function clean(?string $comment): ?string
    {
        return $comment !== null && trim($comment) !== '' ? mb_substr(trim($comment), 0, 500) : null;
    }
}
