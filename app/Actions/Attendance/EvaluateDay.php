<?php

declare(strict_types=1);

namespace App\Actions\Attendance;

use App\Models\AttendanceIncident;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\IncidentType;
use App\Support\Attendance\ComputeWorkedTime;
use App\Support\Attendance\DayCoverage;
use App\Support\Attendance\WorkdayPlan;
use App\Support\CompanyTime;
use App\Support\Settings;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Evalúa un día laboral de un empleado y genera sus incidencias (SPEC-06 §3 y §4). Es idempotente: la clave
 * única (empleado, día, tipo, auto_key) impide duplicados aunque se ejecute dos veces (RF-ASI-01, CA-ASI-06).
 */
final class EvaluateDay
{
    public function __construct(private readonly ComputeWorkedTime $worked, private readonly DayCoverage $coverage) {}

    /** @return int incidencias nuevas creadas */
    public function handle(Employee $employee, string $workDate): int
    {
        $plan = WorkdayPlan::for($employee, $workDate);
        if (! $plan->hasSchedule) { // RN-ASI-09
            return 0;
        }

        $records = AttendanceRecord::query()->where('employee_id', $employee->id)->where('local_work_date', $workDate)->orderBy('id')->get();
        $created = 0;

        if ($records->isNotEmpty() && ($plan->isHoliday || $plan->isRestDay)) {
            $code = $plan->isHoliday ? 'HOLIDAY_WORKED' : 'REST_DAY_WORKED';
            $created += (int) $this->raise($employee, $workDate, $code, '', null, $plan->isHoliday ? 'Checó en día festivo.' : 'Checó en día de descanso.');
        }

        if (! $plan->isWorkingDay()) {
            return $created;
        }

        $entries = $records->filter(fn (AttendanceRecord $r) => $r->event_type->value === 'ENTRY');

        if ($entries->isEmpty()) {
            if (! $this->coverage->covers($employee, $workDate)) { // RN-ASI-11
                $created += (int) $this->raise($employee, $workDate, 'ABSENCE', '', null, 'Día laboral sin ninguna entrada registrada.');
            }

            return $created;
        }

        $first = $entries->first();
        $late = $plan->lateMinutes($first->recorded_at);
        if ($late !== null) { // RN-ASI-07: solo la primera entrada del día
            $created += (int) $this->raise($employee, $workDate, 'LATE', (string) $first->id, $first->id, "Entrada {$late} min después de la hora esperada.");
        }

        $result = $this->worked->handle($records);
        $maxHours = max(1, (int) Settings::get('max_open_shift_hours', 16));
        foreach ($result['unclosed'] as $open) {
            $created += (int) $this->raise($employee, $workDate, 'MISSING_PUNCH', (string) $open->id, $open->id, 'Jornada con entrada sin salida; no se cuenta como horas trabajadas hasta corregirla.');
            if ($open->recorded_at->lt(now()->subHours($maxHours))) {
                $created += (int) $this->raise($employee, $workDate, 'OPEN_SHIFT_CLOSED', (string) $open->id, $open->id, "Jornada abierta más de {$maxHours} horas; cerrada automáticamente.");
            }
        }

        $lastExit = $records->filter(fn (AttendanceRecord $r) => $r->event_type->value === 'EXIT')->last();
        if ($lastExit !== null && $plan->end !== null && $lastExit->recorded_at->lt($plan->end)) { // informativa, sin tolerancia
            $at = CompanyTime::toLocal($lastExit->recorded_at)->format('H:i');
            $created += (int) $this->raise($employee, $workDate, 'EARLY_EXIT', (string) $lastExit->id, $lastExit->id, "Salida a las {$at}, antes de la hora esperada.");
        }

        return $created;
    }

    private function raise(Employee $employee, string $workDate, string $code, string $autoKey, ?int $recordId, string $description): bool
    {
        $typeId = IncidentType::query()->where('code', $code)->value('id');
        if ($typeId === null) {
            return false; // catálogo sin sembrar: no se inventan tipos
        }

        $attributes = ['employee_id' => $employee->id, 'incident_date' => $workDate, 'incident_type_id' => $typeId, 'auto_key' => $autoKey];

        try {
            return DB::transaction(function () use ($attributes, $recordId, $description): bool {
                if (AttendanceIncident::query()->where($attributes)->exists()) {
                    return false;
                }
                AttendanceIncident::create($attributes + [
                    'source' => 'SYSTEM', 'attendance_record_id' => $recordId, 'description' => $description, 'status' => 'OPEN',
                ]);

                return true;
            });
        } catch (UniqueConstraintViolationException) {
            return false; // otra ejecución la creó primero
        }
    }
}
