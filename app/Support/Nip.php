<?php

declare(strict_types=1);

namespace App\Support;

/** Reglas del NIP personal (SPEC-03 §2, RN-NIP-01/04). Solo funciones puras: el hash vive en Employee. */
final class Nip
{
    public static function length(): int
    {
        return max(4, min(8, (int) Settings::get('nip_length', 6)));
    }

    /** Genera un NIP aleatorio no trivial con la longitud configurada. */
    public static function generate(?int $length = null): string
    {
        $length ??= self::length();

        do {
            $nip = '';
            for ($i = 0; $i < $length; $i++) {
                $nip .= (string) random_int(0, 9);
            }
        } while (self::isTrivial($nip));

        return $nip;
    }

    /** RN-NIP-04: rechaza ceros, repetidos, ascendentes y descendentes consecutivos. */
    public static function isTrivial(string $nip): bool
    {
        if (preg_match('/^(\d)\1+$/', $nip) === 1) {
            return true;
        }

        $digits = array_map('intval', str_split($nip));
        $ascending = $descending = true;
        for ($i = 1; $i < count($digits); $i++) {
            $ascending = $ascending && $digits[$i] === ($digits[$i - 1] + 1) % 10;
            $descending = $descending && $digits[$i] === ($digits[$i - 1] + 9) % 10;
        }

        return $ascending || $descending;
    }
}
