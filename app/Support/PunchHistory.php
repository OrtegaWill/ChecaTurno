<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Employee;
use Illuminate\Support\Facades\DB;

/**
 * ¿El empleado ya tiene checadas? (CA-EMP-02.) Se resuelve por el contenedor
 * para poder sustituirla en pruebas sin crear tablas dentro de una transacción.
 */
class PunchHistory
{
    public function exists(Employee $employee): bool
    {
        return DB::table('attendance_records')->where('employee_id', $employee->id)->exists();
    }
}
