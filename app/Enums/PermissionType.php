<?php

declare(strict_types=1);

namespace App\Enums;

/** Tipos de permiso (SPEC-07 §2). `UNPAID` se destaca en la prenómina; el sistema no calcula el descuento. */
enum PermissionType: string
{
    case Personal = 'PERSONAL';
    case Medical = 'MEDICAL';
    case Unpaid = 'UNPAID';
    case Other = 'OTHER';

    public function label(): string
    {
        return match ($this) {
            self::Personal => 'Personal',
            self::Medical => 'Médico',
            self::Unpaid => 'Sin goce de sueldo',
            self::Other => 'Otro',
        };
    }
}
