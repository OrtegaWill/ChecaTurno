<?php

declare(strict_types=1);

namespace App\Support\Reports;

use App\Enums\IncidentStatus;
use App\Enums\PermissionType;
use App\Models\AttendanceIncident;
use Carbon\CarbonImmutable;

/** Un día de un empleado dentro de un reporte: lo trabajado, lo programado y todas sus marcas (SPEC-08 §2). */
final class DayRow
{
    /**
     * @param  list<AttendanceIncident>  $incidents  incidencias del día que siguen vigentes (sin las superadas por una corrección)
     */
    public function __construct(
        public readonly int $employeeId,
        public readonly string $date,
        public readonly bool $hasSchedule,
        public readonly bool $isRestDay,
        public readonly bool $isHoliday,
        public readonly ?string $holidayName,
        public readonly bool $isOpen,
        public readonly bool $isToday,
        public readonly ?CarbonImmutable $entry,
        public readonly ?CarbonImmutable $exit,
        public readonly int $workedMinutes,
        public readonly int $completeShifts,
        public readonly int $scheduledMinutes,
        public readonly bool $vacation,
        public readonly ?PermissionType $permission,
        public readonly bool $corrected,
        public readonly array $incidents,
    ) {}

    public function isWorkingDay(): bool
    {
        return $this->hasSchedule && ! $this->isRestDay && ! $this->isHoliday;
    }

    public function incident(string $code): ?AttendanceIncident
    {
        foreach ($this->incidents as $incident) {
            if ($incident->type->code === $code) {
                return $incident;
            }
        }

        return null;
    }

    /** @return list<string> */
    public function marks(): array
    {
        $marks = [];
        if (! $this->hasSchedule) {
            $marks[] = 'Sin horario';
        }
        if ($this->isHoliday) {
            $marks[] = 'Festivo'.($this->holidayName !== null ? " ({$this->holidayName})" : '');
        } elseif ($this->hasSchedule && $this->isRestDay) {
            $marks[] = 'Descanso';
        }
        if ($this->vacation) {
            $marks[] = 'Vacaciones';
        }
        if ($this->permission !== null) {
            $marks[] = $this->permission === PermissionType::Unpaid ? 'Permiso sin goce' : 'Permiso con goce';
        }
        foreach ([
            'ABSENCE' => 'Falta', 'LATE' => 'Retardo', 'MISSING_PUNCH' => 'Checada omitida', 'EARLY_EXIT' => 'Salida anticipada',
            'HOLIDAY_WORKED' => 'Festivo trabajado', 'REST_DAY_WORKED' => 'Descanso trabajado',
        ] as $code => $label) {
            $incident = $this->incident($code);
            if ($incident !== null) {
                $marks[] = $label.($incident->status === IncidentStatus::Justified ? ' (justificado)' : '');
            }
        }
        if ($this->corrected) {
            $marks[] = 'Corregido';
        }
        if ($this->isToday) {
            $marks[] = 'En curso';
        }

        return $marks;
    }
}
