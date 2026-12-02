<?php

declare(strict_types=1);

namespace App\Enums;

/** Estados de una computadora autorizada (SPEC-04 §3.3). */
enum DeviceStatus: string
{
    case Pending = 'PENDING';
    case Active = 'ACTIVE';
    case Disabled = 'DISABLED';
    case Revoked = 'REVOKED';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pendiente de activar',
            self::Active => 'Activa',
            self::Disabled => 'Desactivada',
            self::Revoked => 'Revocada',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::Pending => 'secondary',
            self::Active => 'success',
            self::Disabled => 'warning',
            self::Revoked => 'danger',
        };
    }
}
