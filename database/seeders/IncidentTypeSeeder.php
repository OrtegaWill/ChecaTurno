<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\IncidentType;
use Illuminate\Database\Seeder;

/** Catálogo de incidencias de docs/03-datos/schema-referencia.sql (SPEC-06 §5). */
class IncidentTypeSeeder extends Seeder
{
    public function run(): void
    {
        $types = [
            ['LATE', 'Retardo', 'Entrada posterior a la hora de entrada más la tolerancia', true],
            ['ABSENCE', 'Falta', 'Día laboral sin asistencia válida, sin vacaciones, permiso ni festivo', true],
            ['MISSING_PUNCH', 'Checada omitida', 'Falta la entrada o la salida de una jornada', true],
            ['EARLY_EXIT', 'Salida anticipada', 'Salida antes de la hora de salida del horario', true],
            ['OPEN_SHIFT_CLOSED', 'Jornada abierta cerrada', 'Entrada sin salida que excedió el máximo permitido', true],
            ['HOLIDAY_WORKED', 'Trabajó en día festivo', 'Checada en día festivo; se marca para revisión de prenómina', true],
            ['REST_DAY_WORKED', 'Trabajó en día de descanso', 'Checada en día no laboral de su horario; se marca para revisión', true],
            ['OTHER', 'Otra incidencia', 'Incidencia capturada manualmente', false],
        ];

        foreach ($types as [$code, $name, $description, $system]) {
            IncidentType::firstOrCreate(['code' => $code], ['name' => $name, 'description' => $description, 'is_system_generated' => $system]);
        }
    }
}
