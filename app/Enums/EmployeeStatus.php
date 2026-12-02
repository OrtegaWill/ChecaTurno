<?php

declare(strict_types=1);

namespace App\Enums;

enum EmployeeStatus: string
{
    case Active = 'ACTIVE';
    case Inactive = 'INACTIVE';
    case Terminated = 'TERMINATED';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Activo',
            self::Inactive => 'Suspendido',
            self::Terminated => 'Baja',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::Active => 'success',
            self::Inactive => 'warning',
            self::Terminated => 'secondary',
        };
    }

    /** Solo un empleado activo puede checar (RF-EMP-05). */
    public function canPunch(): bool
    {
        return $this === self::Active;
    }
}
