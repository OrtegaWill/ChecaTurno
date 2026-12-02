<?php

declare(strict_types=1);

namespace App\Support\Reports;

/** Tiempo en `HH:MM` (RN-REP-05). Las diferencias negativas llevan signo. */
final class Hm
{
    public static function format(int $minutes): string
    {
        $sign = $minutes < 0 ? '-' : '';
        $abs = abs($minutes);

        return sprintf('%s%02d:%02d', $sign, intdiv($abs, 60), $abs % 60);
    }
}
