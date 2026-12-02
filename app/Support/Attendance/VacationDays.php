<?php

declare(strict_types=1);

namespace App\Support\Attendance;

use App\Models\Employee;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;

/** Días solicitados de una vacación: días laborales del horario del empleado, sin festivos (SPEC-07 §1.2, CA-VAC-02). */
final class VacationDays
{
    /** @return list<string> fechas `Y-m-d` laborales entre las dos fechas, inclusive */
    public static function workingDates(Employee $employee, string $start, string $end): array
    {
        $dates = [];
        foreach (CarbonPeriod::create(CarbonImmutable::parse($start), CarbonImmutable::parse($end)) as $day) {
            $date = $day->toDateString();
            if (WorkdayPlan::for($employee, $date)->isWorkingDay()) {
                $dates[] = $date;
            }
        }

        return $dates;
    }

    public static function count(Employee $employee, string $start, string $end): int
    {
        return count(self::workingDates($employee, $start, $end));
    }
}
