<?php

declare(strict_types=1);

namespace App\Enums;

/** Tipos de corrección de checadas (SPEC-06 §7). La checada original nunca se modifica. */
enum CorrectionType: string
{
    case Annotation = 'ANNOTATION';
    case Void = 'VOID';
    case Replacement = 'REPLACEMENT';
    case ManualEntry = 'MANUAL_ENTRY';

    public function label(): string
    {
        return match ($this) {
            self::Annotation => 'Anotación',
            self::Void => 'Anulación',
            self::Replacement => 'Sustitución',
            self::ManualEntry => 'Checada manual',
        };
    }

    /** ¿Necesita una checada original como objetivo? */
    public function needsRecord(): bool
    {
        return $this !== self::ManualEntry;
    }

    /** ¿Crea una checada nueva? */
    public function createsRecord(): bool
    {
        return $this === self::Replacement || $this === self::ManualEntry;
    }

    /** ¿Deja de contar la checada original? */
    public function removesOriginal(): bool
    {
        return $this === self::Void || $this === self::Replacement;
    }
}
