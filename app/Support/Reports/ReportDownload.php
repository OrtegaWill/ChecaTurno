<?php

declare(strict_types=1);

namespace App\Support\Reports;

use App\Exports\ReportExport;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\Response;
use Maatwebsite\Excel\Excel as ExcelWriter;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Genera el archivo de un reporte y lo entrega al usuario autenticado (RF-EXP-04): nunca se guarda en un
 * directorio público ni queda en disco más allá de la respuesta.
 */
final class ReportDownload
{
    public const XLSX = 'xlsx';

    public const PDF = 'pdf';

    public function respond(ReportDocument $document, ReportFilters $filters, string $format): Response|BinaryFileResponse
    {
        $name = $document->fileName($filters);

        if ($format === self::XLSX) {
            return Excel::download(new ReportExport($document), $name.'.xlsx', ExcelWriter::XLSX)->deleteFileAfterSend();
        }

        $options = new Options;
        $options->set('isRemoteEnabled', false);
        $options->set('isPhpEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans'); // incluye acentos y ñ
        $pdf = new Dompdf($options);
        $pdf->loadHtml(view('reports.pdf', ['doc' => $document])->render());
        $pdf->setPaper('letter', 'landscape');
        $pdf->render();

        return new Response((string) $pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$name.'.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
