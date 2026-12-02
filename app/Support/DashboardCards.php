<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\EmployeeStatus;
use App\Models\Employee;
use App\Models\User;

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

    /**
     * Alertas del panel, limitadas al alcance del usuario. RF-HOR-04: empleados activos sin horario vigente.
     *
     * @return list<string>
     */
    public static function alerts(?User $user = null): array
    {
        if ($user === null) {
            return [];
        }

        $today = CompanyTime::now()->toDateString();
        $withoutSchedule = Employee::query()->visibleTo($user)
            ->where('status', EmployeeStatus::Active->value)
            ->whereDoesntHave('scheduleAssignments', fn ($q) => $q
                ->whereDate('effective_from', '<=', $today)
                ->where(fn ($w) => $w->whereNull('effective_to')->orWhereDate('effective_to', '>=', $today)))
            ->count();

        return $withoutSchedule > 0 ? ["Sin horario asignado: {$withoutSchedule} empleado(s) activo(s). No generan retardos ni faltas."] : [];
    }
}
