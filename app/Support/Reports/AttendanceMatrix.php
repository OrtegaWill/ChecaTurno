<?php

declare(strict_types=1);

namespace App\Support\Reports;

use App\Enums\IncidentStatus;
use App\Enums\PermissionType;
use App\Enums\PunchEvent;
use App\Enums\RequestStatus;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceIncident;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\EmployeeScheduleAssignment;
use App\Models\Holiday;
use App\Models\PermissionRequest;
use App\Models\VacationRequest;
use App\Support\Attendance\ComputeWorkedTime;
use App\Support\CompanyTime;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;

/**
 * Los días de un grupo de empleados en un periodo, derivados de checadas efectivas, horarios, incidencias,
 * solicitudes y correcciones aprobadas (RN-REP-01: no hay tabla de reportes). Carga todo por bloques de consultas,
 * no por empleado y día, para cumplir RF-EXP-03 en hosting compartido.
 *
 * Solo hay filas hasta hoy: el día de hoy se muestra «en curso» y no cuenta en los totales (SPEC-06 §2: un día se
 * evalúa al cerrarse).
 */
final class AttendanceMatrix
{
    public function __construct(private readonly ComputeWorkedTime $worked) {}

    /**
     * @param  Collection<int, Employee>  $employees
     * @return array<int, list<DayRow>> por id de empleado, en orden de fecha
     */
    public function build(Collection $employees, string $from, string $to): array
    {
        $ids = $employees->pluck('id')->all();
        if ($ids === []) {
            return [];
        }

        $today = CompanyTime::now()->toDateString();
        $last = min($to, $today);
        $zone = CompanyTime::timezone();
        $rangeStartUtc = CarbonImmutable::parse($from, $zone)->startOfDay()->utc();
        $rangeEndUtc = CarbonImmutable::parse($to, $zone)->addDay()->startOfDay()->utc();

        $records = AttendanceRecord::query()->effective()->whereIn('employee_id', $ids)->whereBetween('local_work_date', [$from, $to])
            ->orderBy('recorded_at')->orderBy('id')->get()
            ->groupBy(fn (AttendanceRecord $r) => $r->employee_id.'|'.$r->local_work_date->toDateString());

        $corrected = AttendanceCorrection::query()->where('status', AttendanceCorrection::APPROVED)
            ->whereIn('employee_id', $ids)->whereBetween('work_date', [$from, $to])->get()
            ->mapWithKeys(fn (AttendanceCorrection $c) => [$c->employee_id.'|'.$c->work_date->toDateString() => true]);

        $incidents = AttendanceIncident::query()->with('type')->whereIn('employee_id', $ids)->whereBetween('incident_date', [$from, $to])
            ->where('status', '!=', IncidentStatus::Closed->value)->orderBy('id')->get()
            ->groupBy(fn (AttendanceIncident $i) => $i->employee_id.'|'.$i->incident_date->toDateString());

        $vacations = VacationRequest::query()->whereIn('employee_id', $ids)->where('status', RequestStatus::Approved->value)
            ->whereDate('start_date', '<=', $to)->whereDate('end_date', '>=', $from)->get()->groupBy('employee_id');

        $permissions = PermissionRequest::query()->whereIn('employee_id', $ids)->where('status', RequestStatus::Approved->value)
            ->where('start_at', '<', $rangeEndUtc)->where('end_at', '>', $rangeStartUtc)->get()->groupBy('employee_id');

        $holidays = Holiday::query()->whereBetween('holiday_date', [$from, $to])->get()
            ->mapWithKeys(fn (Holiday $h) => [$h->holiday_date->toDateString() => $h->name]);

        $assignments = EmployeeScheduleAssignment::query()->with('schedule.days')->whereIn('employee_id', $ids)
            ->orderByDesc('effective_from')->get()->groupBy('employee_id');

        $result = [];
        foreach ($employees as $employee) {
            $start = max($from, $employee->hire_date->toDateString());
            $end = $employee->termination_date !== null ? min($last, $employee->termination_date->toDateString()) : $last;
            $result[$employee->id] = [];
            if ($start > $end) {
                continue;
            }

            foreach (CarbonPeriod::create($start, $end) as $day) {
                $date = $day->toDateString();
                $key = $employee->id.'|'.$date;
                $assignment = ($assignments->get($employee->id) ?? collect())->first(
                    fn (EmployeeScheduleAssignment $a) => $a->effective_from->toDateString() <= $date
                        && ($a->effective_to === null || $a->effective_to->toDateString() >= $date),
                );
                $scheduleDay = $assignment?->schedule->days->firstWhere('iso_weekday', $day->dayOfWeekIso);
                $isHoliday = $holidays->has($date);
                $isRest = $assignment !== null && $scheduleDay === null;

                /** @var Collection<int, AttendanceRecord> $dayRecords */
                $dayRecords = $records->get($key) ?? collect();
                $time = $this->worked->handle($dayRecords);
                $entry = $dayRecords->first(fn (AttendanceRecord $r) => $r->event_type === PunchEvent::Entry);
                $exit = $dayRecords->last(fn (AttendanceRecord $r) => $r->event_type === PunchEvent::Exit);

                $dayStartUtc = CarbonImmutable::parse($date, $zone)->startOfDay()->utc();
                $dayEndUtc = $dayStartUtc->addDay();
                $dayPermissions = ($permissions->get($employee->id) ?? collect())->filter(
                    fn (PermissionRequest $p) => $p->start_at->lt($dayEndUtc) && $p->end_at->gt($dayStartUtc),
                );
                $permission = $dayPermissions->isEmpty() ? null
                    : ($dayPermissions->contains(fn (PermissionRequest $p) => $p->permission_type === PermissionType::Unpaid)
                        ? PermissionType::Unpaid : $dayPermissions->first()->permission_type);

                $result[$employee->id][] = new DayRow(
                    employeeId: $employee->id,
                    date: $date,
                    hasSchedule: $assignment !== null,
                    isRestDay: $isRest,
                    isHoliday: $isHoliday,
                    holidayName: $holidays->get($date),
                    isOpen: $date >= $today,
                    isToday: $date === $today,
                    entry: $entry !== null ? CompanyTime::toLocal($entry->recorded_at) : null,
                    exit: $exit !== null ? CompanyTime::toLocal($exit->recorded_at) : null,
                    workedMinutes: $time['minutes'],
                    completeShifts: $time['complete_shifts'],
                    scheduledMinutes: $scheduleDay !== null && ! $isHoliday ? $scheduleDay->durationMinutes() : 0,
                    vacation: ($vacations->get($employee->id) ?? collect())->contains(
                        fn (VacationRequest $v) => $v->start_date->toDateString() <= $date && $v->end_date->toDateString() >= $date,
                    ),
                    permission: $permission,
                    corrected: $corrected->has($key),
                    incidents: ($incidents->get($key) ?? collect())->all(),
                );
            }
        }

        return $result;
    }
}
