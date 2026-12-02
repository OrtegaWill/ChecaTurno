<?php

declare(strict_types=1);

namespace App\Support\Attendance;

use App\Models\Employee;
use App\Models\Holiday;
use App\Support\CompanyTime;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Lo que se espera de un empleado en una fecha laboral (SPEC-06 §2 y §3, RN-ASI-08/09/13).
 * Todas las horas del horario son locales de la empresa; los instantes que se comparan llegan en UTC.
 */
final class WorkdayPlan
{
    public function __construct(
        public readonly bool $hasSchedule,
        public readonly bool $isHoliday,
        public readonly bool $isRestDay,
        public readonly ?CarbonImmutable $start,
        public readonly ?CarbonImmutable $end,
        public readonly int $toleranceMinutes,
    ) {}

    public static function for(Employee $employee, string $workDate): self
    {
        $isHoliday = Holiday::isHoliday($workDate);
        $assignment = $employee->scheduleOn($workDate);

        if ($assignment === null) { // RN-ASI-09: sin asignación vigente no hay evaluación
            return new self(false, $isHoliday, false, null, null, 0);
        }

        $date = CarbonImmutable::parse($workDate, CompanyTime::timezone());
        $day = $assignment->schedule->days->firstWhere('iso_weekday', $date->dayOfWeekIso);

        if ($day === null) {
            return new self(true, $isHoliday, true, null, null, (int) $assignment->schedule->late_tolerance_minutes);
        }

        $start = CarbonImmutable::parse($workDate.' '.$day->startHm(), CompanyTime::timezone());
        $end = CarbonImmutable::parse($workDate.' '.$day->endHm(), CompanyTime::timezone());
        if ($day->endsNextDay()) {
            $end = $end->addDay();
        }

        return new self(true, $isHoliday, false, $start, $end, (int) $assignment->schedule->late_tolerance_minutes);
    }

    /** Día laboral del horario, no festivo (candidato a falta, retardo y salida anticipada). */
    public function isWorkingDay(): bool
    {
        return $this->hasSchedule && ! $this->isRestDay && ! $this->isHoliday;
    }

    /**
     * Minutos de retardo de una entrada, o null si no es retardo (RN: hora truncada al minuto, comparada con
     * entrada esperada + tolerancia; el retardo mide desde la entrada esperada, no desde la tolerancia).
     */
    public function lateMinutes(CarbonInterface $entryUtc): ?int
    {
        if (! $this->isWorkingDay() || $this->start === null) {
            return null;
        }

        $entry = CompanyTime::toLocal($entryUtc)->startOfMinute();
        if ($entry->lessThanOrEqualTo($this->start->addMinutes($this->toleranceMinutes))) {
            return null;
        }

        return (int) $this->start->diffInMinutes($entry);
    }
}
