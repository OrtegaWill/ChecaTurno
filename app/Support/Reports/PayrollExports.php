<?php

declare(strict_types=1);

namespace App\Support\Reports;

use App\Models\AttendanceCorrection;
use App\Models\PayrollExport;
use App\Support\CompanyTime;
use Illuminate\Support\Collection;

/**
 * Consultas sobre el registro de exportaciones de prenómina. Sirven al aviso «este periodo ya fue exportado»
 * (RN-COR-06, D-11): las correcciones de un periodo ya exportado se permiten, pero el sistema avisa.
 */
final class PayrollExports
{
    /** La exportación más reciente que incluyó a este empleado en esa fecha local `Y-m-d`, si hay alguna. */
    public static function coveringDate(int $employeeId, string $date): ?PayrollExport
    {
        return PayrollExport::query()->whereDate('period_start', '<=', $date)->whereDate('period_end', '>=', $date)
            ->orderByDesc('exported_at')->orderByDesc('id')->get()
            ->first(fn (PayrollExport $e) => in_array($employeeId, $e->employee_ids, true));
    }

    /** El texto del aviso de RN-COR-06 para una corrección sobre este empleado y fecha, o null si el periodo no se ha exportado. */
    public static function noticeFor(int $employeeId, string $date): ?string
    {
        $export = self::coveringDate($employeeId, $date);
        if ($export === null) {
            return null;
        }

        return 'Este periodo ya fue exportado como prenómina ('.$export->period_start->format('d/m/Y').' al '.$export->period_end->format('d/m/Y')
            .', el '.$export->exported_at->setTimezone(CompanyTime::timezone())->format('d/m/Y H:i').'). '
            .'La corrección se permite, pero esa exportación ya no refleja los datos vigentes: vuelve a exportar la prenómina si corresponde.';
    }

    /**
     * Exportaciones que se traslapan con un periodo, de la más reciente a la más antigua.
     *
     * @return Collection<int, PayrollExport>
     */
    public static function overlapping(string $from, string $to): Collection
    {
        return PayrollExport::query()->with('user')->whereDate('period_start', '<=', $to)->whereDate('period_end', '>=', $from)
            ->orderByDesc('exported_at')->orderByDesc('id')->get();
    }

    /** Correcciones aprobadas después de la exportación, sobre días y empleados que esta incluyó. */
    public static function correctionsSince(PayrollExport $export): int
    {
        return AttendanceCorrection::query()->where('status', AttendanceCorrection::APPROVED)
            ->where('approved_at', '>=', $export->exported_at)
            ->whereIn('employee_id', $export->employee_ids)
            ->whereDate('work_date', '>=', $export->period_start)->whereDate('work_date', '<=', $export->period_end)
            ->count();
    }
}
