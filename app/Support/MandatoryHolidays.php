<?php

declare(strict_types=1);

namespace App\Support;

use Carbon\CarbonImmutable;

/** Días de descanso obligatorio, art. 74 LFT (punto de partida a confirmar con asesoría; RF-FES-02). */
final class MandatoryHolidays
{
    /** @return array<string, string> fecha 'Y-m-d' => nombre */
    public static function forYear(int $year): array
    {
        $holidays = [
            self::date($year, 1, 1) => 'Año Nuevo',
            self::nthMonday($year, 2, 1) => 'Día de la Constitución',
            self::nthMonday($year, 3, 3) => 'Natalicio de Benito Juárez',
            self::date($year, 5, 1) => 'Día del Trabajo',
            self::date($year, 9, 16) => 'Día de la Independencia',
            self::nthMonday($year, 11, 3) => 'Día de la Revolución',
            self::date($year, 12, 25) => 'Navidad',
        ];

        // Transmisión del Poder Ejecutivo Federal: cada seis años (2024, 2030, 2036...).
        if ($year >= 2024 && ($year - 2024) % 6 === 0) {
            $holidays[self::date($year, 10, 1)] = 'Transmisión del Poder Ejecutivo Federal';
        }

        ksort($holidays);

        return $holidays;
    }

    private static function date(int $year, int $month, int $day): string
    {
        return CarbonImmutable::create($year, $month, $day)->toDateString();
    }

    private static function nthMonday(int $year, int $month, int $nth): string
    {
        $first = CarbonImmutable::create($year, $month, 1);
        $offset = (1 - $first->dayOfWeekIso + 7) % 7;

        return $first->addDays($offset + 7 * ($nth - 1))->toDateString();
    }
}
