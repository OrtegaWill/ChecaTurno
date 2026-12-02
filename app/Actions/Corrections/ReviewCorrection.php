<?php

declare(strict_types=1);

namespace App\Actions\Corrections;

use App\Actions\Attendance\EvaluateDay;
use App\Exceptions\RequestRejected;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\User;
use App\Support\Attendance\SequenceValidator;
use App\Support\Audit;
use App\Support\CompanyTime;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Aprueba o rechaza una corrección (RN-COR-02: solo el administrador). Al aprobar se crea, si corresponde, la
 * checada nueva con `source = ADMIN_CORRECTION`; la original queda intacta pero deja de ser efectiva (RN-COR-04).
 * Después se rehace el cálculo del día si ya estaba cerrado (RF-ASI-04).
 */
final class ReviewCorrection
{
    public function __construct(private readonly EvaluateDay $evaluateDay) {}

    /** @throws RequestRejected */
    public function approve(User $reviewer, AttendanceCorrection $correction, ?string $comment, bool $autoApproved = false): void
    {
        DB::transaction(function () use ($reviewer, $correction, $comment, $autoApproved): void {
            $employee = Employee::query()->whereKey($correction->employee_id)->lockForUpdate()->firstOrFail();
            $fresh = AttendanceCorrection::query()->lockForUpdate()->findOrFail($correction->id);

            if (! $fresh->isPending()) {
                throw new RequestRejected('Esta corrección ya fue resuelta.');
            }

            // RN-COR-03: se vuelve a validar con el estado actual (pudo cambiar desde la propuesta).
            if ($fresh->correction_type->needsRecord() && ! AttendanceRecord::query()->effective()->whereKey($fresh->attendance_record_id)->exists()) {
                throw new RequestRejected('La checada ya no está vigente; rechaza esta corrección y propón otra.');
            }
            if (! SequenceValidator::isValid(self::simulate($fresh))) {
                throw new RequestRejected('La corrección dejaría una secuencia de checadas inválida.');
            }

            $resultingId = null;
            if ($fresh->correction_type->createsRecord()) {
                $workDate = $fresh->work_date->toDateString();
                $sequenceNo = 1 + (int) AttendanceRecord::query()->where('employee_id', $employee->id)->where('local_work_date', $workDate)->max('sequence_no');
                $resultingId = AttendanceRecord::create([
                    'employee_id' => $employee->id,
                    'device_id' => null,
                    'event_type' => $fresh->proposed_event_type,
                    'recorded_at' => $fresh->proposed_recorded_at,
                    'local_work_date' => $workDate,
                    'sequence_no' => $sequenceNo,
                    'timezone' => CompanyTime::timezone(),
                    'source' => 'ADMIN_CORRECTION',
                ])->id;
            }

            $fresh->update([
                'status' => AttendanceCorrection::APPROVED,
                'approved_by_user_id' => $reviewer->id,
                'approved_at' => now(),
                'review_comment' => $comment !== null && trim($comment) !== '' ? trim($comment) : null,
                'resulting_record_id' => $resultingId,
            ]);

            Audit::record(
                $autoApproved ? 'correction.auto_approved' : 'correction.approved',
                $fresh,
                ['status' => AttendanceCorrection::PENDING],
                ['status' => AttendanceCorrection::APPROVED, 'resulting_record_id' => $resultingId],
                $autoApproved
                    ? "Corrección propuesta y aprobada por el administrador en el mismo acto ({$fresh->correction_type->label()}, empleado #{$employee->id})"
                    : "Corrección aprobada ({$fresh->correction_type->label()}, empleado #{$employee->id})",
            );

            $this->recalculate($employee, $fresh->work_date->toDateString());
        });
    }

    /** @throws RequestRejected */
    public function reject(User $reviewer, AttendanceCorrection $correction, string $comment): void
    {
        if (trim($comment) === '') {
            throw new RequestRejected('Indica el motivo del rechazo.');
        }

        DB::transaction(function () use ($reviewer, $correction, $comment): void {
            $fresh = AttendanceCorrection::query()->lockForUpdate()->findOrFail($correction->id);
            if (! $fresh->isPending()) {
                throw new RequestRejected('Esta corrección ya fue resuelta.');
            }

            $fresh->update([
                'status' => AttendanceCorrection::REJECTED,
                'approved_by_user_id' => $reviewer->id,
                'approved_at' => now(),
                'review_comment' => trim($comment),
            ]);
            Audit::record('correction.rejected', $fresh, ['status' => AttendanceCorrection::PENDING], ['status' => AttendanceCorrection::REJECTED], "Corrección rechazada (empleado #{$fresh->employee_id})");
        });
    }

    /**
     * Las checadas efectivas de la fecha como quedarían si la corrección se aprobara (en memoria; no escribe nada).
     *
     * @return Collection<int, AttendanceRecord>
     */
    public static function simulate(AttendanceCorrection $correction): Collection
    {
        $records = AttendanceRecord::query()->effective()
            ->where('employee_id', $correction->employee_id)->where('local_work_date', $correction->work_date->toDateString())
            ->get();

        if ($correction->correction_type->removesOriginal()) {
            $records = $records->reject(fn (AttendanceRecord $r) => $r->id === $correction->attendance_record_id);
        }

        if ($correction->correction_type->createsRecord()) {
            $new = new AttendanceRecord;
            $new->forceFill(['id' => PHP_INT_MAX, 'event_type' => $correction->proposed_event_type, 'recorded_at' => $correction->proposed_recorded_at]);
            $records->push($new);
        }

        return $records->values();
    }

    /** RF-ASI-04: si el día ya se evaluó, se rehace; si no, el cierre normal lo hará con los datos corregidos. */
    private function recalculate(Employee $employee, string $workDate): void
    {
        $evaluated = DB::table('attendance_day_evaluations')->where('employee_id', $employee->id)->where('work_date', $workDate)->exists();
        if ($evaluated) {
            $this->evaluateDay->handle($employee, $workDate);
        }
    }
}
