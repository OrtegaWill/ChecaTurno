<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Employee;

/** Número de empleado: 1 a 6 dígitos, se guarda normalizado sin ceros a la izquierda (SPEC-03 §1). */
final class EmployeeCode
{
    public static function isValid(string $code): bool
    {
        return preg_match('/^\d{1,6}$/', $code) === 1 && ltrim($code, '0') !== '';
    }

    public static function normalize(string $code): string
    {
        return ltrim(trim($code), '0');
    }

    /** Siguiente número disponible (máximo numérico + 1). */
    public static function next(): string
    {
        $max = Employee::query()->pluck('employee_code')->map(fn ($c) => (int) $c)->max() ?? 0;

        return (string) ($max + 1);
    }
}
