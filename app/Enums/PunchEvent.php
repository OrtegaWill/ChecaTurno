<?php

declare(strict_types=1);

namespace App\Enums;

/** Eventos de una checada (SPEC-06 §1). Los de comida existen pero están deshabilitados al inicio. */
enum PunchEvent: string
{
    case Entry = 'ENTRY';
    case MealStart = 'MEAL_START';
    case MealEnd = 'MEAL_END';
    case Exit = 'EXIT';

    public function label(): string
    {
        return match ($this) {
            self::Entry => 'Entrada',
            self::MealStart => 'Salida a comida',
            self::MealEnd => 'Regreso de comida',
            self::Exit => 'Salida',
        };
    }

    /** Frase para la confirmación: «Entrada registrada». */
    public function registeredLabel(): string
    {
        return $this->label().' registrada';
    }
}
