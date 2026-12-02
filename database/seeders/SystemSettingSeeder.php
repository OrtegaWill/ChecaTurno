<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\SystemSetting;
use App\Support\Settings;
use Illuminate\Database\Seeder;

class SystemSettingSeeder extends Seeder
{
    /** Valores por defecto de docs/03-datos/schema-referencia.sql y decisiones-pendientes.md. */
    public function run(): void
    {
        $defaults = [
            ['system_name', 'ChecaTurno', 'string', 'Nombre del sistema'],
            ['company_name', 'Bella Qeen', 'string', 'Se muestra en el reloj checador'],
            ['company_location', 'México', 'string', 'Se muestra en el reloj checador'],
            ['timezone', 'America/Mexico_City', 'string', 'Zona horaria de la empresa'],
            ['meal_break_enabled', '0', 'bool', '0 = solo entrada y salida; 1 = habilita comida'],
            ['late_tolerance_default_minutes', '10', 'int', 'Tolerancia propuesta al crear horarios'],
            ['min_minutes_between_punches', '5', 'int', 'Intervalo mínimo entre checadas del mismo empleado'],
            ['max_open_shift_hours', '16', 'int', 'Una jornada abierta más antigua se cierra como omitida'],
            ['nip_length', '6', 'int', 'Longitud del NIP'],
            ['nip_max_failed_attempts', '5', 'int', 'Intentos antes de bloquear'],
            ['nip_lock_minutes', '5', 'int', 'Duración del bloqueo'],
            ['activation_code_minutes', '15', 'int', 'Vigencia del código de activación'],
            ['device_ip_restriction_enabled', '0', 'bool', 'Restricción opcional por IP'],
            ['device_allowed_ips', '[]', 'json', 'Lista de IP o rangos permitidos'],
        ];

        foreach ($defaults as [$key, $value, $type, $description]) {
            SystemSetting::firstOrCreate(
                ['setting_key' => $key],
                ['setting_value' => $value, 'value_type' => $type, 'description' => $description],
            );
        }

        Settings::flush();
    }
}
