<?php

declare(strict_types=1);

namespace App\Support\Attendance;

use App\Enums\PunchEvent;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Support\Settings;
use Carbon\CarbonInterface;

/**
 * Siguiente evento permitido según el último evento efectivo del empleado (SPEC-06 §1, RN-ASI-01/03/05).
 * Sin comida: ENTRY → EXIT. Con comida: ENTRY → MEAL_START → MEAL_END → EXIT; si el empleado no registró la
 * comida, la salida directa también se permite (decisión de Fase 6: una comida omitida no impide checar la salida).
 * Una checada anulada por una corrección aprobada ya no cuenta como último evento.
 */
final class PunchSequence
{
    public function for(Employee $employee, CarbonInterface $now): PunchState
    {
        $last = AttendanceRecord::query()->effective()->where('employee_id', $employee->id)->orderByDesc('recorded_at')->orderByDesc('id')->first();

        if ($last === null || $last->event_type === PunchEvent::Exit) {
            return new PunchState($last, false, false, [PunchEvent::Entry], null);
        }

        // RN-ASI-05: una jornada abierta más allá del máximo ya no admite salida; solo una entrada nueva.
        $maxHours = max(1, (int) Settings::get('max_open_shift_hours', 16));
        if ($last->recorded_at->lt($now->copy()->subHours($maxHours))) {
            return new PunchState($last, true, true, [PunchEvent::Entry], null);
        }

        $meal = Settings::mealBreakEnabled();
        $allowed = match ($last->event_type) {
            PunchEvent::Entry => $meal ? [PunchEvent::MealStart, PunchEvent::Exit] : [PunchEvent::Exit],
            PunchEvent::MealStart => [PunchEvent::MealEnd],
            default => [PunchEvent::Exit],
        };

        return new PunchState($last, true, false, $allowed, $last->local_work_date->toDateString());
    }
}
