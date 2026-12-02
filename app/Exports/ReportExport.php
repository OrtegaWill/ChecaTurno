<?php

declare(strict_types=1);

namespace App\Exports;

use App\Support\Reports\ReportDocument;
use App\Support\Reports\ReportTable;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * `.xlsx` de un reporte (RF-EXP-01). Escribe las mismas filas que la pantalla (CA-REP-03). Ningún texto se interpreta
 * como fórmula: se prefija con apóstrofo si empieza con `=`, `+`, `-` o `@` (RNF-EXP-01) y además se guarda siempre
 * como texto, salvo los enteros pequeños (conteos y números de empleado).
 */
final class ReportExport extends DefaultValueBinder implements FromArray, ShouldAutoSize, WithCustomValueBinder, WithStyles, WithTitle
{
    private int $headingRow = 0;

    public function __construct(private readonly ReportDocument $document) {}

    /** @return list<list<string>> */
    public function array(): array
    {
        $doc = $this->document;
        $rows = [[$doc->company], [$doc->table->title], ['Periodo: '.$doc->period], ["Generado el {$doc->generatedAt} por {$doc->generatedBy}"]];
        foreach ($doc->table->notices as $notice) {
            $rows[] = ['AVISO: '.$notice];
        }
        $rows[] = [];
        $this->headingRow = count($rows) + 1;
        $rows[] = $doc->table->columns;

        foreach ($doc->table->rows as $row) {
            $rows[] = $row;
        }

        if ($doc->table->notes !== []) {
            $rows[] = [];
            foreach ($doc->table->notes as $note) {
                $rows[] = [$note];
            }
        }

        return array_map(fn (array $row) => array_map(ReportTable::safeCell(...), $row), $rows);
    }

    /** @return array<int, array<string, mixed>> */
    public function styles(Worksheet $sheet): array
    {
        $this->array();

        return [1 => ['font' => ['bold' => true, 'size' => 14]], 2 => ['font' => ['bold' => true]], $this->headingRow => ['font' => ['bold' => true]]];
    }

    public function title(): string
    {
        return mb_substr(preg_replace('/[\\\\\/?*:\[\]]/', ' ', $this->document->table->title) ?? 'Reporte', 0, 31);
    }

    public function bindValue(Cell $cell, mixed $value): bool
    {
        if (is_string($value) && preg_match('/^(0|[1-9]\d{0,5})$/', $value) !== 1) {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }
}
