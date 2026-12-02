<?php

declare(strict_types=1);

namespace App\Support\Reports;

use App\Models\User;
use App\Support\CompanyTime;
use App\Support\Settings;

/** Un reporte con el encabezado de RF-EXP-02: empresa, periodo, fecha y hora de generación (hora local) y quién lo generó. */
final class ReportDocument
{
    public function __construct(
        public readonly ReportTable $table,
        public readonly string $company,
        public readonly string $period,
        public readonly string $generatedAt,
        public readonly string $generatedBy,
    ) {}

    public static function make(ReportTable $table, ReportFilters $filters, User $user): self
    {
        return new self(
            $table,
            (string) Settings::get('company_name', 'ChecaTurno'),
            $filters->periodLabel(),
            CompanyTime::now()->format('d/m/Y H:i'),
            $user->name,
        );
    }

    /** Nombre de archivo ASCII, sin datos personales: `prenomina_2026-12-07_2026-12-13`. */
    public function fileName(ReportFilters $filters): string
    {
        return str_replace('-permisos', '_permisos', $this->table->key).'_'.$filters->from.'_'.$filters->to;
    }
}
