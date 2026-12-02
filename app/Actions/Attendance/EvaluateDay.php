<?php

declare(strict_types=1);

namespace App\Actions\Attendance;

use App\Enums\IncidentStatus;
use App\Enums\JustificationType;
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
 *
 * Solo cuenta las checadas efectivas (sin anular, SPEC-06 §7). Al rehacerse tras una corrección aprobada, las
 * incidencias del sistema cuya condición ya no se cumple pasan a `CLOSED` con nota, sin perder historial (RF-ASI-04).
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

        $records = AttendanceRecord::query()->effective()->where('employee_id', $employee->id)->where('local_work_date', $workDate)
            ->orderBy('recorded_at')->orderBy('id')->get();
        $created = 0;
        /** @var list<string> $holds condiciones que se cumplen (código|clave), cubiertas o no */
        $holds = [];

        if ($records->isNotEmpty() && ($plan->isHoliday || $plan->isRestDay)) {
            $code = $plan->isHoliday ? 'HOLIDAY_WORKED' : 'REST_DAY_WORKED';
            $holds[] = $code.'|';
            $created += (int) $this->raise($employee, $workDate, $code, '', null, $plan->isHoliday ? 'Checó en día festivo.' : 'Checó en día de descanso.');
        }

        if (! $plan->isWorkingDay()) {
            return $created + $this->supersede($employee, $workDate, $holds);
        }

        $entries = $records->filter(fn (AttendanceRecord $r) => $r->event_type->value === 'ENTRY');

        if ($entries->isEmpty()) {
            $holds[] = 'ABSENCE|';
            if (! $this->coverage->covers($employee, $workDate)) { // RN-ASI-11
                $created += (int) $this->raise($employee, $workDate, 'ABSENCE', '', null, 'Día laboral sin ninguna entrada registrada.');
            }

            return $created + $this->supersede($employee, $workDate, $holds);
        }

        $first = $entries->first();
        $late = $plan->lateMinutes($first->recorded_at);
        if ($late !== null) { // RN-ASI-07: solo la primera entrada del día
            $holds[] = 'LATE|'.$first->id;
            $created += (int) $this->raise($employee, $workDate, 'LATE', (string) $first->id, $first->id, "Entrada {$late} min después de la hora esperada.",
                $this->coverage->justificationFor($employee, $workDate, $first->recorded_at)); // RN-ASI-12, CA-ASI-10
        }

        $result = $this->worked->handle($records);
        $maxHours = max(1, (int) Settings::get('max_open_shift_hours', 16));
        foreach ($result['unclosed'] as $open) {
            $holds[] = 'MISSING_PUNCH|'.$open->id;
            $created += (int) $this->raise($employee, $workDate, 'MISSING_PUNCH', (string) $open->id, $open->id, 'Jornada con entrada sin salida; no se cuenta como horas trabajadas hasta corregirla.');
            if ($open->recorded_at->lt(now()->subHours($maxHours))) {
                $holds[] = 'OPEN_SHIFT_CLOSED|'.$open->id;
                $created += (int) $this->raise($employee, $workDate, 'OPEN_SHIFT_CLOSED', (string) $open->id, $open->id, "Jornada abierta más de {$maxHours} horas; cerrada automáticamente.");
            }
        }

        $lastExit = $records->filter(fn (AttendanceRecord $r) => $r->event_type->value === 'EXIT')->last();
        if ($lastExit !== null && $plan->end !== null && $lastExit->recorded_at->lt($plan->end)) { // informativa, sin tolerancia
            $at = CompanyTime::toLocal($lastExit->recorded_at)->format('H:i');
            $holds[] = 'EARLY_EXIT|'.$lastExit->id;
            $created += (int) $this->raise($employee, $workDate, 'EARLY_EXIT', (string) $lastExit->id, $lastExit->id, "Salida a las {$at}, antes de la hora esperada.",
                $this->coverage->justificationFor($employee, $workDate, $lastExit->recorded_at));
        }

        return $created + $this->supersede($employee, $workDate, $holds);
    }

    /**
     * RF-ASI-04: las incidencias del sistema de ese día cuya condición ya no se cumple (por una corrección aprobada)
     * quedan `CLOSED` con una nota; la incidencia se conserva. No cuenta como incidencia nueva.
     *
     * @param  list<string>  $holds
     */
    private function supersede(Employee $employee, string $workDate, array $holds): int
    {
        $stale = AttendanceIncident::query()->with('type')
            ->where('employee_id', $employee->id)->whereDate('incident_date', $workDate)
            ->where('source', 'SYSTEM')->where('status', '!=', IncidentStatus::Closed->value)->get()
            ->reject(fn (AttendanceIncident $i) => in_array($i->type->code.'|'.$i->auto_key, $holds, true));

        foreach ($stale as $incident) {
            $incident->update([
                'status' => IncidentStatus::Closed->value,
                'review_comment' => 'Superada: la condición ya no se cumple tras una corrección aprobada.',
                'reviewed_at' => now(),
            ]);
        }

        return 0;
    }

    /**
     * @param  array{type: JustificationType, vacation_request_id: ?int, permission_request_id: ?int}|null  $justification  nace `JUSTIFIED`
     */
    private function raise(Employee $employee, string $workDate, string $code, string $autoKey, ?int $recordId, string $description, ?array $justification = null): bool
    {
        $typeId = IncidentType::query()->where('code', $code)->value('id');
        if ($typeId === null) {
            return false; // catálogo sin sembrar: no se inventan tipos
        }

        $attributes = ['employee_id' => $employee->id, 'incident_date' => $workDate, 'incident_type_id' => $typeId, 'auto_key' => $autoKey];

        try {
            return DB::transaction(function () use ($attributes, $recordId, $description, $justification): bool {
                if (AttendanceIncident::query()->where($attributes)->exists()) {
                    return false;
                }
                AttendanceIncident::create($attributes + [
                    'source' => 'SYSTEM', 'attendance_record_id' => $recordId, 'description' => $description,
                    'status' => $justification !== null ? IncidentStatus::Justified->value : IncidentStatus::Open->value,
                ] + ($justification === null ? [] : [
                    'justification_type' => $justification['type']->value,
                    'vacation_request_id' => $justification['vacation_request_id'],
                    'permission_request_id' => $justification['permission_request_id'],
                    'reviewed_at' => now(),
                    'review_comment' => 'Justificada automáticamente por una solicitud aprobada.',
                ]));

                return true;
            });
        } catch (UniqueConstraintViolationException) {
            return false; // otra ejecución la creó primero
        }
    }
}
