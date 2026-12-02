<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\Schema;

/**
 * ¿Hay jornadas abiertas en este momento? (SPEC-03 §6.1 paso 2, CA-CFG-02.)
 * La tabla de checadas llega en la Fase 5; allí se implementa la consulta real. Se resuelve por el contenedor
 * para poder sustituirla en pruebas.
 */
class OpenShifts
{
    public function exist(): bool
    {
        if (! Schema::hasTable('attendance_records')) {
            return false;
        }

        // Fase 5: reemplazar por la consulta de jornadas sin salida.
        return false;
    }
}
