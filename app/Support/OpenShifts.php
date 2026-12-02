<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * ¿Hay jornadas abiertas en este momento? (SPEC-03 §6.1 paso 2, CA-CFG-02.) Una jornada está abierta cuando la
 * última checada efectiva de un empleado no es una salida. Se resuelve por el contenedor para sustituirla en pruebas.
 */
class OpenShifts
{
    public function exist(): bool
    {
        $voided = fn (string $alias) => fn ($q) => $q->select(DB::raw(1))->from('attendance_corrections as c')
            ->whereColumn('c.attendance_record_id', $alias.'.id')->where('c.status', 'APPROVED')->whereIn('c.correction_type', ['VOID', 'REPLACEMENT']);

        // Solo checadas efectivas: una anulada por una corrección aprobada no abre ni cierra jornadas.
        return DB::table('attendance_records as r')
            ->where('r.event_type', '!=', 'EXIT')
            ->whereNotExists($voided('r'))
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('attendance_records as n')
                ->whereColumn('n.employee_id', 'r.employee_id')->whereColumn('n.recorded_at', '>', 'r.recorded_at')
                ->whereNotExists($voided('n')))
            ->exists();
    }
}
