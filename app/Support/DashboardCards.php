<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Estructura del dashboard (SPEC-08 §1). En la Fase 2 los valores son cero: las consultas reales
 * se enchufan en las Fases 3 a 6 reemplazando `value` en cada tarjeta.
 */
final class DashboardCards
{
    /** @return list<array{key: string, title: string, value: int, hint: string, variant: string}> */
    public static function cards(): array
    {
        return [
            ['key' => 'present', 'title' => 'Presentes', 'value' => 0, 'hint' => 'Con jornada abierta o cerrada hoy', 'variant' => 'success'],
            ['key' => 'absent', 'title' => 'Ausentes aún', 'value' => 0, 'hint' => 'Esperados y sin entrada', 'variant' => 'warning'],
            ['key' => 'late', 'title' => 'Retardos de hoy', 'value' => 0, 'hint' => 'Entradas después de la tolerancia', 'variant' => 'warning'],
            ['key' => 'pending_requests', 'title' => 'Solicitudes pendientes', 'value' => 0, 'hint' => 'Vacaciones y permisos', 'variant' => 'primary'],
            ['key' => 'open_incidents', 'title' => 'Incidencias abiertas', 'value' => 0, 'hint' => 'Por revisar', 'variant' => 'danger'],
            ['key' => 'active_devices', 'title' => 'Equipos activos', 'value' => 0, 'hint' => 'Computadoras autorizadas', 'variant' => 'secondary'],
        ];
    }

    /** @return list<string> */
    public static function alerts(): array
    {
        return [];
    }
}
