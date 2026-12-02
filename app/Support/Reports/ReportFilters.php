<?php

declare(strict_types=1);

namespace App\Support\Reports;

use Carbon\CarbonImmutable;

/** Filtros comunes de los reportes (SPEC-08 §2). Las fechas son locales de la empresa, formato `Y-m-d`. */
final class ReportFilters
{
    /** Tope de días de un reporte: en hosting compartido ≈ 1 mes de 10 empleados sin problema (RF-EXP-03). */
    public const MAX_DAYS = 93;

    public function __construct(
        public readonly string $from,
        public readonly string $to,
        public readonly ?int $employeeId = null,
        public readonly ?int $departmentId = null,
        public readonly ?int $supervisorId = null,
        public readonly ?string $status = null,
    ) {}

    /**
     * Periodo por omisión: la semana (lunes a domingo) que contiene a `$today`.
     *
     * @return array{0: string, 1: string}
     */
    public static function defaultWeek(string $today): array
    {
        $monday = CarbonImmutable::parse($today)->startOfWeek(CarbonImmutable::MONDAY);

        return [$monday->toDateString(), $monday->addDays(6)->toDateString()];
    }

    /** @param array<string, mixed> $input datos ya validados del formulario de filtros */
    public static function fromInput(array $input, string $today): self
    {
        $from = isset($input['desde']) && $input['desde'] !== '' ? (string) $input['desde'] : null;
        $to = isset($input['hasta']) && $input['hasta'] !== '' ? (string) $input['hasta'] : null;
        if ($from === null && $to === null) {
            [$from, $to] = self::defaultWeek($today);
        } elseif ($to === null) { // solo «desde»: una semana a partir de ahí
            $to = CarbonImmutable::parse($from)->addDays(6)->toDateString();
        } elseif ($from === null) {
            $from = CarbonImmutable::parse($to)->subDays(6)->toDateString();
        }

        return new self(
            $from,
            $to,
            self::intOrNull($input['empleado'] ?? null),
            self::intOrNull($input['departamento'] ?? null),
            self::intOrNull($input['supervisor'] ?? null),
            isset($input['estatus']) && $input['estatus'] !== '' ? (string) $input['estatus'] : null,
        );
    }

    /** @return array<string, string|int> los filtros no vacíos, con los nombres del formulario (para enlaces y auditoría) */
    public function toQuery(): array
    {
        return array_filter([
            'desde' => $this->from, 'hasta' => $this->to, 'empleado' => $this->employeeId,
            'departamento' => $this->departmentId, 'supervisor' => $this->supervisorId, 'estatus' => $this->status,
        ], fn ($v) => $v !== null && $v !== '');
    }

    public function periodLabel(): string
    {
        return CarbonImmutable::parse($this->from)->format('d/m/Y').' al '.CarbonImmutable::parse($this->to)->format('d/m/Y');
    }

    private static function intOrNull(mixed $value): ?int
    {
        return $value === null || $value === '' ? null : (int) $value;
    }
}
