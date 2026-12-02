<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Employee;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ¿El empleado ya tiene checadas? (CA-EMP-02.) La tabla llega en la Fase 5; se resuelve por el contenedor
 * para poder sustituirla en pruebas sin crear tablas dentro de una transacción.
 */
class PunchHistory
{
    public function exists(Employee $employee): bool
    {
        if (! Schema::hasTable('attendance_records')) {
            return false;
        }

        return DB::table('attendance_records')->where('employee_id', $employee->id)->exists();
    }
}
