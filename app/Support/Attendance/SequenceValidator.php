<?php

declare(strict_types=1);

namespace App\Support\Attendance;

use App\Enums\PunchEvent;
use App\Models\AttendanceRecord;

/**
 * ¿Las checadas efectivas de una fecha laboral forman una secuencia válida? (RN-COR-03.)
 * ENTRY → [MEAL_START → MEAL_END →] EXIT, y la comida puede omitirse. Una jornada puede quedar abierta al final
 * (el cierre diario la reporta como checada omitida); lo inválido es el orden: doble entrada, salida sin entrada, etc.
 */
final class SequenceValidator
{
    /**
     * @param  iterable<AttendanceRecord>  $records  checadas efectivas de una misma fecha laboral
     */
    public static function isValid(iterable $records): bool
    {
        $sorted = collect($records)->sortBy([['recorded_at', 'asc'], ['id', 'asc']])->values();
        $last = null; // null = sin jornada abierta

        foreach ($sorted as $record) {
            $allowed = match ($last) {
                null, PunchEvent::Exit => [PunchEvent::Entry],
                PunchEvent::Entry => [PunchEvent::MealStart, PunchEvent::Exit],
                PunchEvent::MealStart => [PunchEvent::MealEnd],
                PunchEvent::MealEnd => [PunchEvent::Exit],
            };

            if (! in_array($record->event_type, $allowed, true)) {
                return false;
            }
            $last = $record->event_type;
        }

        return true;
    }
}
