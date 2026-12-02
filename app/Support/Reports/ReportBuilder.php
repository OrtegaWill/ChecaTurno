<?php

declare(strict_types=1);

namespace App\Support\Reports;

use App\Enums\IncidentStatus;
use App\Enums\JustificationType;
use App\Enums\PermissionType;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceIncident;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\PermissionRequest;
use App\Models\User;
use App\Models\VacationBalance;
use App\Models\VacationRequest;
use App\Support\Attendance\WorkdayPlan;
use App\Support\CompanyTime;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Calcula los reportes de SPEC-08 §2. Cada uno devuelve un `ReportTable` con texto ya formateado; el alcance sale
 * siempre del permiso del usuario (CA-REP-02, SPEC-01) y nunca de lo que mande el navegador.
 *
 * No existen horas extra, dobles ni triples (RN-REP-03, ADR-006): solo trabajadas, programadas y su diferencia.
 */
final class ReportBuilder
{
    public function __construct(private readonly AttendanceMatrix $matrix) {}

    /**
     * Empleados que el usuario puede ver en este reporte, ya con los filtros aplicados. Un empleado fuera de alcance da 404.
     *
     * @return Collection<int, Employee>
     */
    public function employees(User $user, string $key, ReportFilters $filters): Collection
    {
        $scoped = Employee::query()->inScopeOf($user, ReportCatalog::viewPermission($key), false);

        if ($filters->employeeId !== null) {
            (clone $scoped)->findOrFail($filters->employeeId);
        }

        return $scoped
            ->when($filters->employeeId !== null, fn (Builder $q) => $q->whereKey($filters->employeeId))
            ->when($filters->departmentId !== null, fn (Builder $q) => $q->where('department_id', $filters->departmentId))
            ->when($filters->supervisorId !== null, fn (Builder $q) => $q->where('supervisor_id', $filters->supervisorId))
            ->whereDate('hire_date', '<=', $filters->to)
            ->where(fn (Builder $q) => $q->whereNull('termination_date')->orWhereDate('termination_date', '>=', $filters->from))
            ->orderBy('last_name')->orderBy('second_last_name')->orderBy('first_name')->orderBy('id')
            ->get();
    }

    public function build(User $user, string $key, ReportFilters $filters): ReportTable
    {
        return $this->forEmployees($user, $key, $this->employees($user, $key, $filters), $filters);
    }

    /** «Mis registros»: la asistencia propia, sin más filtros que las fechas (SPEC-08 §2). */
    public function own(User $user, Employee $employee, ReportFilters $filters): ReportTable
    {
        return $this->attendance($user, collect([$employee]), $filters, 'mis-registros', 'Mis registros');
    }

    /**
     * @param  Collection<int, Employee>  $employees
     */
    public function forEmployees(User $user, string $key, Collection $employees, ReportFilters $filters): ReportTable
    {
        return match ($key) {
            'asistencia' => $this->attendance($user, $employees, $filters, $key, ReportCatalog::label($key)),
            'checadas' => $this->punches($employees, $filters),
            'retardos' => $this->lates($employees, $filters),
            'faltas' => $this->absences($employees, $filters),
            'incidencias' => $this->incidents($employees, $filters),
            'vacaciones-permisos' => $this->requests($employees, $filters),
            'resumen' => $this->summary($employees, $filters),
            ReportCatalog::PAYROLL => $this->payroll($employees, $filters),
            default => abort(404),
        };
    }

    /**
     * RN-REP-06: incidencias sin revisar del periodo para los empleados del reporte.
     *
     * @param  Collection<int, Employee>  $employees
     */
    public function openIncidents(Collection $employees, ReportFilters $filters): int
    {
        return AttendanceIncident::query()->whereIn('employee_id', $employees->pluck('id'))
            ->where('status', IncidentStatus::Open->value)
            ->whereBetween('incident_date', [$filters->from, $filters->to])->count();
    }

    /** @param Collection<int, Employee> $employees */
    private function attendance(User $user, Collection $employees, ReportFilters $filters, string $key, string $title): ReportTable
    {
        $days = $this->matrix->build($employees, $filters->from, $filters->to);
        $canCorrect = $user->can('corrections.propose');
        $rows = [];
        $links = [];
        foreach ($employees as $employee) {
            foreach ($days[$employee->id] ?? [] as $day) {
                if ($day->corrected && $canCorrect) {
                    $links[count($rows)] = route('corrections.day', [$employee->id, $day->date]);
                }
                $rows[] = [
                    $employee->fullName(),
                    self::date($day->date),
                    self::weekday($day->date),
                    $day->entry?->format('H:i') ?? '',
                    $day->exit?->format('H:i') ?? '',
                    $day->completeShifts > 0 || $day->workedMinutes > 0 ? Hm::format($day->workedMinutes) : '',
                    $day->scheduledMinutes > 0 ? Hm::format($day->scheduledMinutes) : '',
                    implode(', ', $day->marks()),
                ];
            }
        }

        return new ReportTable($key, $title, ['Empleado', 'Fecha', 'Día', 'Entrada', 'Salida', 'Horas trabajadas', 'Horas programadas', 'Marcas'], $rows,
            notes: [
                'Horas en formato HH:MM; la hora de las checadas es la del servidor, en la zona horaria de la empresa.',
                'Una jornada sin salida no cuenta como horas trabajadas hasta que se corrija. «Corregido» indica que el día tiene una corrección aprobada; el detalle está en Correcciones.',
                'El día en curso se muestra, pero no cuenta en los totales de los demás reportes.',
            ],
            links: $links);
    }

    /** @param Collection<int, Employee> $employees */
    private function punches(Collection $employees, ReportFilters $filters): ReportTable
    {
        $records = AttendanceRecord::query()->with('device')->whereIn('employee_id', $employees->pluck('id'))
            ->whereBetween('local_work_date', [$filters->from, $filters->to])
            ->orderBy('recorded_at')->orderBy('id')->get();

        $voided = AttendanceCorrection::query()->where('status', AttendanceCorrection::APPROVED)
            ->whereIn('attendance_record_id', $records->pluck('id'))->whereIn('correction_type', ['VOID', 'REPLACEMENT'])->get()->keyBy('attendance_record_id');
        $created = AttendanceCorrection::query()->where('status', AttendanceCorrection::APPROVED)
            ->whereIn('resulting_record_id', $records->pluck('id'))->get()->keyBy('resulting_record_id');

        $byEmployee = $records->groupBy('employee_id');
        $rows = [];
        foreach ($employees as $employee) {
            foreach ($byEmployee->get($employee->id, collect()) as $record) {
                $void = $voided->get($record->id);
                $made = $created->get($record->id);
                $rows[] = [
                    $employee->fullName(),
                    self::date($record->local_work_date->toDateString()),
                    CompanyTime::format($record->recorded_at),
                    $record->event_type->label(),
                    $record->source === 'ADMIN_CORRECTION' ? 'Corrección del administrador' : 'Equipo: '.($record->device->name ?? 'sin equipo'),
                    $void === null ? 'Vigente' : ($void->correction_type->value === 'VOID' ? 'Anulada por corrección' : 'Sustituida por corrección'),
                    $void->reason ?? $made->reason ?? '',
                ];
            }
        }

        return new ReportTable('checadas', ReportCatalog::label('checadas'), ['Empleado', 'Fecha laboral', 'Fecha y hora', 'Evento', 'Origen', 'Estado', 'Motivo de la corrección'], $rows,
            notes: ['Las checadas anuladas o sustituidas se conservan: ya no cuentan en las horas, pero su registro original no se borra.']);
    }

    /** @param Collection<int, Employee> $employees */
    private function lates(Collection $employees, ReportFilters $filters): ReportTable
    {
        $rows = [];
        foreach ($this->incidentsOf('LATE', $employees, $filters) as $incident) {
            $minutes = $incident->record !== null
                ? WorkdayPlan::for($incident->employee, $incident->incident_date->toDateString())->lateMinutes($incident->record->recorded_at)
                : null;
            $rows[] = [
                self::date($incident->incident_date->toDateString()),
                $incident->employee->fullName(),
                $minutes !== null ? (string) $minutes : '',
                self::justificationState($incident),
                self::justificationType($incident),
            ];
        }

        return new ReportTable('retardos', ReportCatalog::label('retardos'), ['Fecha', 'Empleado', 'Minutos de retardo', 'Estado', 'Justificación'], $rows,
            notes: ['Los minutos se miden desde la hora de entrada del horario; la tolerancia solo decide si hay retardo.']);
    }

    /** @param Collection<int, Employee> $employees */
    private function absences(Collection $employees, ReportFilters $filters): ReportTable
    {
        $rows = [];
        foreach ($this->incidentsOf('ABSENCE', $employees, $filters) as $incident) {
            $rows[] = [
                self::date($incident->incident_date->toDateString()),
                $incident->employee->fullName(),
                $incident->status === IncidentStatus::Justified ? 'Justificada' : ($incident->status === IncidentStatus::Open ? 'Pendiente de revisión' : 'Injustificada'),
                self::justificationType($incident),
                $incident->review_comment ?? '',
            ];
        }

        return new ReportTable('faltas', ReportCatalog::label('faltas'), ['Fecha', 'Empleado', 'Estado', 'Justificación', 'Comentario de revisión'], $rows,
            notes: ['Una falta pendiente de revisión se cuenta como injustificada en la prenómina hasta que se justifique.']);
    }

    /** @param Collection<int, Employee> $employees */
    private function incidents(Collection $employees, ReportFilters $filters): ReportTable
    {
        $allowed = array_keys(ReportCatalog::statuses('incidencias'));
        $rows = [];
        $incidents = AttendanceIncident::query()->with(['employee', 'type', 'reviewer'])->whereIn('employee_id', $employees->pluck('id'))
            ->whereBetween('incident_date', [$filters->from, $filters->to])
            ->whereIn('status', $filters->status !== null && in_array($filters->status, $allowed, true) ? [$filters->status] : $allowed)
            ->get()->sortBy([fn ($a, $b) => self::byEmployee($employees, $a->employee_id, $b->employee_id), ['incident_date', 'asc'], ['id', 'asc']]);

        foreach ($incidents as $incident) {
            $rows[] = [
                self::date($incident->incident_date->toDateString()),
                $incident->employee->fullName(),
                $incident->type->name,
                $incident->source === 'MANUAL' ? 'Manual' : 'Sistema',
                $incident->status->label(),
                $incident->description,
                $incident->reviewer->name ?? '',
                $incident->reviewed_at !== null ? CompanyTime::format($incident->reviewed_at) : '',
            ];
        }

        return new ReportTable('incidencias', ReportCatalog::label('incidencias'), ['Fecha', 'Empleado', 'Tipo', 'Origen', 'Estado', 'Descripción', 'Revisó', 'Fecha de revisión'], $rows,
            notes: ['Las incidencias cerradas por haber sido superadas por una corrección no se listan; siguen en la bandeja de incidencias.']);
    }

    /** @param Collection<int, Employee> $employees */
    private function requests(Collection $employees, ReportFilters $filters): ReportTable
    {
        $statuses = array_keys(ReportCatalog::statuses('vacaciones-permisos'));
        $status = $filters->status !== null && in_array($filters->status, $statuses, true) ? [$filters->status] : $statuses;
        $ids = $employees->pluck('id');
        $zone = CompanyTime::timezone();
        $startUtc = CarbonImmutable::parse($filters->from, $zone)->startOfDay()->utc();
        $endUtc = CarbonImmutable::parse($filters->to, $zone)->addDay()->startOfDay()->utc();

        $vacations = VacationRequest::query()->whereIn('employee_id', $ids)->whereIn('status', $status)
            ->whereDate('start_date', '<=', $filters->to)->whereDate('end_date', '>=', $filters->from)->get()->groupBy('employee_id');
        $permissions = PermissionRequest::query()->whereIn('employee_id', $ids)->whereIn('status', $status)
            ->where('start_at', '<', $endUtc)->where('end_at', '>', $startUtc)->get()->groupBy('employee_id');
        $balances = VacationBalance::query()->whereIn('employee_id', $ids)->get()->keyBy(fn (VacationBalance $b) => $b->employee_id.'|'.$b->period_year);

        $rows = [];
        foreach ($employees as $employee) {
            $entries = [];
            foreach ($vacations->get($employee->id, collect()) as $v) {
                $balance = $balances->get($employee->id.'|'.$v->start_date->year);
                $entries[] = [$v->start_date->toDateString(), [
                    $employee->fullName(), 'Vacaciones', self::date($v->start_date->toDateString()), self::date($v->end_date->toDateString()),
                    rtrim(rtrim(number_format((float) $v->requested_days, 2, '.', ''), '0'), '.').' días', $v->status->label(),
                    $balance !== null ? rtrim(rtrim(number_format((float) $balance->days_available, 2, '.', ''), '0'), '.') : '',
                ]];
            }
            foreach ($permissions->get($employee->id, collect()) as $p) {
                $entries[] = [CompanyTime::toLocal($p->start_at)->toDateString(), [
                    $employee->fullName(), 'Permiso: '.$p->permission_type->label(), CompanyTime::format($p->start_at), CompanyTime::format($p->end_at),
                    Hm::format(intdiv($p->end_at->getTimestamp() - $p->start_at->getTimestamp(), 60)).' h', $p->status->label(), '',
                ]];
            }
            usort($entries, fn (array $a, array $b) => $a[0] <=> $b[0]);
            foreach ($entries as [, $row]) {
                $rows[] = $row;
            }
        }

        return new ReportTable('vacaciones-permisos', ReportCatalog::label('vacaciones-permisos'),
            ['Empleado', 'Tipo', 'Desde', 'Hasta', 'Duración', 'Estado', 'Saldo de vacaciones (días)'], $rows,
            notes: ['El saldo es el del año en que inicia la vacación, a la fecha de generación del reporte.']);
    }

    /** @param Collection<int, Employee> $employees */
    private function summary(Collection $employees, ReportFilters $filters): ReportTable
    {
        $days = $this->matrix->build($employees, $filters->from, $filters->to);
        $open = AttendanceIncident::query()->whereIn('employee_id', $employees->pluck('id'))->where('status', IncidentStatus::Open->value)
            ->whereBetween('incident_date', [$filters->from, $filters->to])->get()->groupBy('employee_id');

        $rows = [];
        foreach ($employees as $employee) {
            $t = $this->totals($days[$employee->id] ?? []);
            $rows[] = [
                $employee->fullName(), (string) $t['worked_days'], Hm::format($t['worked']), Hm::format($t['scheduled']), Hm::format($t['worked'] - $t['scheduled']),
                (string) $t['lates'], (string) ($t['absences_justified'] + $t['absences_unjustified']), (string) $open->get($employee->id, collect())->count(),
            ];
        }

        return new ReportTable('resumen', ReportCatalog::label('resumen'),
            ['Empleado', 'Días con asistencia', 'Horas trabajadas', 'Horas programadas', 'Diferencia', 'Retardos', 'Faltas', 'Incidencias abiertas'], $rows,
            notices: $this->incidentNotice($employees, $filters),
            notes: self::periodNotes());
    }

    /** @param Collection<int, Employee> $employees */
    private function payroll(Collection $employees, ReportFilters $filters): ReportTable
    {
        $days = $this->matrix->build($employees, $filters->from, $filters->to);

        $rows = [];
        foreach ($employees as $employee) {
            $t = $this->totals($days[$employee->id] ?? []);
            $rows[] = [
                $employee->employee_code, $employee->fullName(), (string) $t['worked_days'],
                Hm::format($t['worked']), Hm::format($t['scheduled']), Hm::format($t['worked'] - $t['scheduled']),
                (string) $t['lates'], (string) $t['lates_justified'], (string) $t['absences_justified'], (string) $t['absences_unjustified'],
                (string) $t['vacation_days'], (string) $t['permission_paid_days'], (string) $t['permission_unpaid_days'],
                (string) $t['holidays_worked'], (string) $t['rest_days_worked'],
            ];
        }

        return new ReportTable(ReportCatalog::PAYROLL, ReportCatalog::label(ReportCatalog::PAYROLL),
            ['Núm.', 'Empleado', 'Días laborados', 'Horas trabajadas', 'Horas programadas', 'Diferencia', 'Retardos', 'Retardos justificados',
                'Faltas justificadas', 'Faltas injustificadas', 'Vacaciones (días)', 'Permisos con goce (días)', 'Permisos sin goce (días)',
                'Festivos trabajados', 'Descansos trabajados'], $rows,
            notices: $this->incidentNotice($employees, $filters),
            notes: [
                ...self::periodNotes(),
                'La diferencia (trabajadas − programadas) es informativa. Los festivos y descansos trabajados solo se marcan: este reporte no calcula pagos adicionales; eso lo decide quien elabora la nómina.',
                'Horas programadas: las del horario en días laborales, sin festivos; incluye los días de vacaciones y de permiso.',
                'Permisos: días laborales cubiertos por un permiso aprobado; «sin goce» es el tipo «Sin goce de sueldo», el resto es con goce (criterio provisional, pendiente de confirmar).',
            ]);
    }

    /**
     * Totales de los días ya cerrados (hoy y el futuro no cuentan).
     *
     * @param  list<DayRow>  $days
     * @return array<string, int>
     */
    private function totals(array $days): array
    {
        $t = array_fill_keys(['worked_days', 'worked', 'scheduled', 'lates', 'lates_justified', 'absences_justified', 'absences_unjustified',
            'vacation_days', 'permission_paid_days', 'permission_unpaid_days', 'holidays_worked', 'rest_days_worked'], 0);

        foreach ($days as $day) {
            if ($day->isOpen) {
                continue;
            }
            $t['worked'] += $day->workedMinutes;
            $t['scheduled'] += $day->scheduledMinutes;
            $t['worked_days'] += $day->completeShifts > 0 ? 1 : 0;

            $late = $day->incident('LATE');
            if ($late !== null) {
                $t['lates']++;
                $t['lates_justified'] += $late->status === IncidentStatus::Justified ? 1 : 0;
            }
            $absence = $day->incident('ABSENCE');
            if ($absence !== null) {
                $t[$absence->status === IncidentStatus::Justified ? 'absences_justified' : 'absences_unjustified']++;
            }
            if ($day->isWorkingDay()) {
                $t['vacation_days'] += $day->vacation ? 1 : 0;
                if ($day->permission !== null) {
                    $t[$day->permission === PermissionType::Unpaid ? 'permission_unpaid_days' : 'permission_paid_days']++;
                }
            }
            $t['holidays_worked'] += $day->isHoliday && $day->entry !== null ? 1 : 0;
            $t['rest_days_worked'] += $day->hasSchedule && $day->isRestDay && ! $day->isHoliday && $day->entry !== null ? 1 : 0;
        }

        return $t;
    }

    /**
     * Incidencias vigentes de un tipo, con el filtro de estatus «justificado / sin justificar».
     *
     * @param  Collection<int, Employee>  $employees
     * @return Collection<int, AttendanceIncident>
     */
    private function incidentsOf(string $code, Collection $employees, ReportFilters $filters): Collection
    {
        return AttendanceIncident::query()->with(['employee', 'type', 'record'])
            ->whereIn('employee_id', $employees->pluck('id'))
            ->whereHas('type', fn (Builder $q) => $q->where('code', $code))
            ->whereBetween('incident_date', [$filters->from, $filters->to])
            ->where('status', '!=', IncidentStatus::Closed->value)
            ->when($filters->status === 'JUSTIFIED', fn (Builder $q) => $q->where('status', IncidentStatus::Justified->value))
            ->when($filters->status === 'UNJUSTIFIED', fn (Builder $q) => $q->where('status', '!=', IncidentStatus::Justified->value))
            ->get()
            ->sortBy([fn ($a, $b) => self::byEmployee($employees, $a->employee_id, $b->employee_id), ['incident_date', 'asc'], ['id', 'asc']])
            ->values();
    }

    /**
     * @param  Collection<int, Employee>  $employees
     * @return list<string>
     */
    private function incidentNotice(Collection $employees, ReportFilters $filters): array
    {
        $open = $this->openIncidents($employees, $filters);

        return $open > 0 ? ["Hay {$open} ".($open === 1 ? 'incidencia sin revisar' : 'incidencias sin revisar').' en el periodo. Puedes exportar de todos modos, pero los totales pueden cambiar al revisarlas.'] : [];
    }

    /** @return list<string> */
    private static function periodNotes(): array
    {
        return [
            'Los totales cuentan solo los días ya cerrados: el día en curso y los futuros no se incluyen.',
            'Las horas se calculan con las checadas vigentes (con las correcciones aprobadas); una jornada sin salida no suma horas.',
        ];
    }

    private static function justificationState(AttendanceIncident $incident): string
    {
        return match ($incident->status) {
            IncidentStatus::Justified => 'Justificado',
            IncidentStatus::Open => 'Pendiente de revisión',
            default => 'Sin justificar',
        };
    }

    private static function justificationType(AttendanceIncident $incident): string
    {
        $type = $incident->justification_type;

        return $incident->status === IncidentStatus::Justified && $type instanceof JustificationType ? $type->label() : '';
    }

    /**
     * Orden estable por el orden de los empleados del reporte (apellidos, nombre).
     *
     * @param  Collection<int, Employee>  $employees
     */
    private static function byEmployee(Collection $employees, int $a, int $b): int
    {
        $order = $employees->pluck('id')->flip();

        return ($order[$a] ?? PHP_INT_MAX) <=> ($order[$b] ?? PHP_INT_MAX);
    }

    private static function date(string $date): string
    {
        return CarbonImmutable::parse($date)->format('d/m/Y');
    }

    private static function weekday(string $date): string
    {
        return ['Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'][CarbonImmutable::parse($date)->dayOfWeekIso - 1];
    }
}
