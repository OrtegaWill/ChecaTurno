<?php

declare(strict_types=1);

namespace App\Actions\Employees;

use App\Models\Employee;
use App\Support\Audit;
use App\Support\Nip;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/** RN-NIP-02 / RN-NIP-05: restablecer y desbloquear. El NIP no se audita (AuditRedactor). */
final class ManageNip
{
    /** Genera un NIP nuevo, obliga a cambiarlo y lo devuelve para mostrarlo una sola vez. */
    public function reset(Employee $employee): string
    {
        return DB::transaction(function () use ($employee): string {
            $nip = Nip::generate();
            $employee->forceFill([
                'nip_hash' => Hash::make($nip),
                'nip_must_change' => true,
                'nip_changed_at' => null,
                'failed_nip_attempts' => 0,
                'nip_locked_until' => null,
            ])->save();

            Audit::record('employee.nip_reset', $employee, null, null, 'NIP restablecido por el administrador');

            return $nip;
        });
    }

    public function unlock(Employee $employee): void
    {
        DB::transaction(function () use ($employee): void {
            $employee->forceFill(['failed_nip_attempts' => 0, 'nip_locked_until' => null])->save();
            Audit::record('employee.nip_unlocked', $employee, null, null, 'NIP desbloqueado por el administrador');
        });
    }
}
