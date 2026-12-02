<?php

declare(strict_types=1);

namespace App\Enums;

/** Motivo con el que se justifica una incidencia (RF-INC-02). */
enum JustificationType: string
{
    case Vacation = 'VACATION';
    case Permission = 'PERMISSION';
    case MedicalLeave = 'MEDICAL_LEAVE';
    case Other = 'OTHER';

    public function label(): string
    {
        return match ($this) {
            self::Vacation => 'Vacaciones',
            self::Permission => 'Permiso',
            self::MedicalLeave => 'Incapacidad (indica el folio en el comentario)',
            self::Other => 'Otro',
        };
    }
}
