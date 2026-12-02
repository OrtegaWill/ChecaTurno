<?php

declare(strict_types=1);

namespace App\Support\Reports;

/**
 * Un reporte ya calculado: la única fuente de la pantalla, el Excel y el PDF. Como los tres se dibujan desde las
 * mismas filas, el archivo coincide con la pantalla fila por fila (CA-REP-03). Todas las celdas son texto ya
 * formateado (`HH:MM`, `dd/mm/aaaa`; RN-REP-05).
 */
final class ReportTable
{
    /**
     * @param  list<string>  $columns
     * @param  list<list<string>>  $rows
     * @param  list<string>  $notices  avisos del periodo (p. ej. «hay N incidencias sin revisar», RN-REP-06)
     * @param  list<string>  $notes  aclaraciones de las reglas del reporte (se imprimen al pie)
     * @param  array<int, string>  $links  URL interna por índice de fila, solo para la pantalla
     */
    public function __construct(
        public readonly string $key,
        public readonly string $title,
        public readonly array $columns,
        public readonly array $rows,
        public readonly array $notices = [],
        public readonly array $notes = [],
        public readonly array $links = [],
    ) {}

    /**
     * RNF-EXP-01: un texto que empieza con `=`, `+`, `-` o `@` (o tabulador / retorno) se prefija con apóstrofo para
     * que Excel no lo ejecute como fórmula. Se exceptúan las diferencias de tiempo negativas que calcula el sistema
     * (`-02:30`): no son texto del usuario y el Excel las escribe como texto de todos modos.
     */
    public static function safeCell(string $value): string
    {
        if ($value === '' || ! str_contains("=+-@\t\r", $value[0]) || preg_match('/^-\d{2,}:\d{2}$/', $value) === 1) {
            return $value;
        }

        return "'".$value;
    }
}
