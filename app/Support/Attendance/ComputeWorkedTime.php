<?php

declare(strict_types=1);

namespace App\Support\Attendance;

use App\Enums\PunchEvent;
use App\Models\AttendanceRecord;

/**
 * Horas trabajadas de un conjunto de checadas (SPEC-06 §3, RN-ASI-07): suma de cada jornada completa
 * (ENTRY → EXIT), descontando la comida cuando existe. Una jornada sin salida no cuenta (CA-ASI-04).
 * No existen horas extra (ADR-006): el resultado es solo tiempo trabajado.
 */
final class ComputeWorkedTime
{
    /**
     * @param  iterable<AttendanceRecord>  $records  checadas efectivas de una fecha laboral
     * @return array{minutes: int, complete_shifts: int, unclosed: list<AttendanceRecord>}
     */
    public function handle(iterable $records): array
    {
        // Por hora y, a igualdad, por id: una checada agregada por corrección puede tener un id mayor que checadas posteriores.
        $sorted = collect($records)->sortBy([['recorded_at', 'asc'], ['id', 'asc']])->values();

        $seconds = 0;
        $complete = 0;
        $unclosed = [];
        $entry = null;
        $mealStart = null;
        $mealSeconds = 0;

        foreach ($sorted as $record) {
            switch ($record->event_type) {
                case PunchEvent::Entry:
                    if ($entry !== null) { // entrada nueva sin cerrar la anterior
                        $unclosed[] = $entry;
                    }
                    $entry = $record;
                    $mealStart = null;
                    $mealSeconds = 0;
                    break;
                case PunchEvent::MealStart:
                    if ($entry !== null) {
                        $mealStart = $record;
                    }
                    break;
                case PunchEvent::MealEnd:
                    if ($entry !== null && $mealStart !== null) {
                        $mealSeconds += $record->recorded_at->getTimestamp() - $mealStart->recorded_at->getTimestamp();
                        $mealStart = null;
                    }
                    break;
                case PunchEvent::Exit:
                    if ($entry === null) {
                        break; // salida sin entrada: se corrige con una corrección
                    }
                    if ($mealStart !== null) { // salida a comida sin regreso (SPEC-06 §6)
                        $unclosed[] = $entry;
                    } else {
                        $seconds += max(0, $record->recorded_at->getTimestamp() - $entry->recorded_at->getTimestamp() - $mealSeconds);
                        $complete++;
                    }
                    $entry = null;
                    $mealStart = null;
                    $mealSeconds = 0;
                    break;
            }
        }

        if ($entry !== null) {
            $unclosed[] = $entry;
        }

        return ['minutes' => intdiv($seconds, 60), 'complete_shifts' => $complete, 'unclosed' => $unclosed];
    }
}
