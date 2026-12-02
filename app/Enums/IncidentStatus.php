<?php

declare(strict_types=1);

namespace App\Enums;

/** Estado de una incidencia (SPEC-06 §5). */
enum IncidentStatus: string
{
    case Open = 'OPEN';
    case Justified = 'JUSTIFIED';
    case Rejected = 'REJECTED';
    case Closed = 'CLOSED';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Abierta',
            self::Justified => 'Justificada',
            self::Rejected => 'Rechazada',
            self::Closed => 'Cerrada',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::Open => 'warning',
            self::Justified => 'success',
            self::Rejected => 'danger',
            self::Closed => 'secondary',
        };
    }
}
