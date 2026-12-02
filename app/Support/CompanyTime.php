<?php

declare(strict_types=1);

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/** Convierte entre UTC (base de datos) y la zona de la empresa (ADR-003). */
final class CompanyTime
{
    public static function timezone(): string
    {
        return (string) Settings::get('timezone', 'America/Mexico_City');
    }

    public static function now(): CarbonImmutable
    {
        return CarbonImmutable::now(self::timezone());
    }

    public static function toLocal(CarbonInterface $utc): CarbonImmutable
    {
        return CarbonImmutable::instance($utc)->setTimezone(self::timezone());
    }

    /** Fecha laboral (día local) de un instante UTC. */
    public static function workDate(CarbonInterface $utc): string
    {
        return self::toLocal($utc)->toDateString();
    }

    /** dd/mm/aaaa HH:MM en la zona de la empresa. */
    public static function format(CarbonInterface $utc): string
    {
        return self::toLocal($utc)->format('d/m/Y H:i');
    }
}
