<?php

declare(strict_types=1);

namespace App\Actions\Attendance;

use App\Models\Employee;
use App\Support\Attendance\WorkdayPlan;
use App\Support\CompanyTime;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Cierre diario programado (SPEC-06 §4). Evalúa cada día laboral cuando ya pasó la salida esperada más una
 * gracia de 60 min; los días sin horario laboral (festivo, descanso) y los que no tienen salida esperada, a las
 * 02:00 del día siguiente. Recupera hasta 14 días atrás si el cron estuvo caído (RF-ASI-05).
 */
final class EvaluateClosedDays
{
    public const SETTING = 'attendance_last_evaluation_at';

    public const GRACE_MINUTES = 60;

    public const RECOVERY_DAYS = 14;

    public function __construct(private readonly EvaluateDay $evaluateDay) {}

    /** @return array{days: int, incidents: int} */
    public function handle(): array
    {
        $now = CompanyTime::now();
        $days = 0;
        $incidents = 0;

        for ($offset = self::RECOVERY_DAYS; $offset >= 0; $offset--) {
            $date = $now->subDays($offset)->toDateString();

            $employees = Employee::query()
                ->whereDate('hire_date', '<=', $date)
                ->where(fn ($q) => $q->whereNull('termination_date')->orWhereDate('termination_date', '>=', $date))
                ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('attendance_day_evaluations as e')
                    ->whereColumn('e.employee_id', 'employees.id')->where('e.work_date', $date))
                ->get();

            foreach ($employees as $employee) {
                $plan = WorkdayPlan::for($employee, $date);
                if (! $plan->hasSchedule) {
                    continue;
                }

                $closesAt = $plan->isWorkingDay() && $plan->end !== null
                    ? $plan->end->addMinutes(self::GRACE_MINUTES)
                    : $now->setDateFrom(CarbonImmutable::parse($date, CompanyTime::timezone())->addDay())->setTime(2, 0);

                if ($now->lt($closesAt)) {
                    continue;
                }

                DB::transaction(function () use ($employee, $date, &$incidents): void {
                    $incidents += $this->evaluateDay->handle($employee, $date);
                    DB::table('attendance_day_evaluations')->insertOrIgnore(['employee_id' => $employee->id, 'work_date' => $date, 'evaluated_at' => now()]);
                });
                $days++;
            }
        }

        Settings::set(self::SETTING, now()->toIso8601String());

        return ['days' => $days, 'incidents' => $incidents];
    }
}
