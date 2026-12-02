<?php

declare(strict_types=1);

namespace App\Support\Reports;

use App\Enums\IncidentStatus;
use App\Enums\RequestStatus;

/** Los reportes de SPEC-08 §2, con su permiso y los estatus que cada uno admite como filtro. */
final class ReportCatalog
{
    public const PAYROLL = 'prenomina';

    /** @var array<string, array{label: string, description: string}> */
    private const REPORTS = [
        'asistencia' => ['label' => 'Asistencia semanal por empleado', 'description' => 'Por día: entrada, salida, horas trabajadas y programadas, y marcas (retardo, falta, corregido, vacaciones, permiso, festivo).'],
        'checadas' => ['label' => 'Entradas y salidas', 'description' => 'Detalle de checadas con su origen (equipo o corrección) y si siguen vigentes.'],
        'retardos' => ['label' => 'Retardos', 'description' => 'Fecha, empleado, minutos y si está justificado.'],
        'faltas' => ['label' => 'Faltas', 'description' => 'Justificadas e injustificadas.'],
        'incidencias' => ['label' => 'Incidencias', 'description' => 'Abiertas, justificadas y rechazadas.'],
        'vacaciones-permisos' => ['label' => 'Vacaciones y permisos', 'description' => 'Solicitudes, estado y saldo de vacaciones.'],
        'resumen' => ['label' => 'Resumen general', 'description' => 'Totales del periodo por empleado.'],
        self::PAYROLL => ['label' => 'Prenómina (resumen semanal)', 'description' => 'Por empleado: días laborados, horas, retardos, faltas, vacaciones, permisos, festivos y descansos trabajados. Solo administrador.'],
    ];

    /** @return array<string, array{label: string, description: string}> */
    public static function all(): array
    {
        return self::REPORTS;
    }

    public static function exists(string $key): bool
    {
        return isset(self::REPORTS[$key]);
    }

    public static function label(string $key): string
    {
        return self::REPORTS[$key]['label'];
    }

    /** Permiso para consultar el reporte; la prenómina de toda la empresa es solo del administrador (SPEC-01). */
    public static function viewPermission(string $key): string
    {
        return $key === self::PAYROLL ? 'payroll.export' : 'reports.view';
    }

    public static function exportPermission(string $key): string
    {
        return $key === self::PAYROLL ? 'payroll.export' : 'reports.export';
    }

    /**
     * Valores del filtro «estatus» que acepta cada reporte; vacío = el reporte no lo usa.
     *
     * @return array<string, string>
     */
    public static function statuses(string $key): array
    {
        return match ($key) {
            'retardos', 'faltas' => ['JUSTIFIED' => 'Justificado', 'UNJUSTIFIED' => 'Sin justificar'],
            'incidencias' => [
                IncidentStatus::Open->value => IncidentStatus::Open->label(),
                IncidentStatus::Justified->value => IncidentStatus::Justified->label(),
                IncidentStatus::Rejected->value => IncidentStatus::Rejected->label(),
            ],
            'vacaciones-permisos' => collect(RequestStatus::cases())->mapWithKeys(fn (RequestStatus $s) => [$s->value => $s->label()])->all(),
            default => [],
        };
    }
}
