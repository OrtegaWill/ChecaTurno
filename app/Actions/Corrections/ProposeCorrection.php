<?php

declare(strict_types=1);

namespace App\Actions\Corrections;

use App\Enums\CorrectionType;
use App\Enums\PunchEvent;
use App\Exceptions\RequestRejected;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\User;
use App\Support\Attendance\SequenceValidator;
use App\Support\Audit;
use App\Support\CompanyTime;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Propone una corrección de checadas (SPEC-06 §7). El supervisor propone y el administrador aprueba (RN-COR-02);
 * si quien propone es el administrador, se aprueba en el mismo acto y queda el aviso en auditoría.
 * La checada original nunca se modifica: la corrección es un movimiento aparte.
 */
final class ProposeCorrection
{
    public const MIN_REASON = 10;

    public function __construct(private readonly ReviewCorrection $review) {}

    /**
     * @param  string|null  $localDateTime  `Y-m-d H:i` en la zona de la empresa (REPLACEMENT y MANUAL_ENTRY)
     *
     * @throws RequestRejected
     */
    public function handle(
        User $author,
        Employee $employee,
        string $workDate,
        CorrectionType $type,
        string $reason,
        ?int $recordId = null,
        ?PunchEvent $event = null,
        ?string $localDateTime = null,
    ): AttendanceCorrection {
        $reason = trim($reason);
        if (mb_strlen($reason) < self::MIN_REASON) { // RN-COR-01
            throw new RequestRejected('El motivo debe tener al menos '.self::MIN_REASON.' caracteres.');
        }

        $record = null;
        if ($type->needsRecord()) {
            $record = AttendanceRecord::query()->effective()->where('employee_id', $employee->id)->find($recordId);
            if ($record === null || $record->local_work_date->toDateString() !== $workDate) {
                throw new RequestRejected('Elige una checada vigente de ese empleado y esa fecha laboral.');
            }
        }

        $recordedAt = null;
        if ($type->createsRecord()) {
            if ($event === null || $localDateTime === null) {
                throw new RequestRejected('Indica el tipo y la hora de la checada.');
            }
            $recordedAt = $this->parseInstant($workDate, $localDateTime);
        }

        return DB::transaction(function () use ($author, $employee, $workDate, $type, $reason, $record, $event, $recordedAt): AttendanceCorrection {
            Employee::query()->whereKey($employee->id)->lockForUpdate()->firstOrFail();

            if ($record !== null && AttendanceCorrection::query()->where('attendance_record_id', $record->id)->where('status', AttendanceCorrection::PENDING)->exists()) {
                throw new RequestRejected('Esa checada ya tiene una corrección pendiente.');
            }

            $correction = AttendanceCorrection::create([
                'employee_id' => $employee->id,
                'work_date' => $workDate,
                'attendance_record_id' => $record?->id,
                'correction_type' => $type,
                'proposed_event_type' => $event,
                'proposed_recorded_at' => $recordedAt,
                'reason' => $reason,
                'status' => AttendanceCorrection::PENDING,
                'created_by_user_id' => $author->id,
            ]);

            // RN-COR-03: se valida al proponer (y de nuevo al aprobar).
            if (! SequenceValidator::isValid(ReviewCorrection::simulate($correction))) {
                throw new RequestRejected('La corrección dejaría una secuencia de checadas inválida (por ejemplo, dos entradas seguidas o una salida sin entrada).');
            }

            Audit::record('correction.proposed', $correction, null, [
                'type' => $type->value, 'work_date' => $workDate, 'record_id' => $record?->id,
            ], "Corrección propuesta ({$type->label()}) para el empleado #{$employee->id}");

            if ($author->can('corrections.approve')) { // el administrador es el único aprobador
                $this->review->approve($author, $correction, null, autoApproved: true);
            }

            return $correction->refresh();
        });
    }

    /** La hora local se convierte a UTC; no puede ser futura ni salirse de la jornada que se corrige. */
    private function parseInstant(string $workDate, string $localDateTime): CarbonImmutable
    {
        try {
            $local = CarbonImmutable::createFromFormat('Y-m-d H:i', $localDateTime, CompanyTime::timezone());
        } catch (\Throwable) {
            $local = null;
        }
        if ($local === null) {
            throw new RequestRejected('La fecha y hora de la checada no son válidas.');
        }

        $start = CarbonImmutable::parse($workDate, CompanyTime::timezone())->startOfDay();
        if ($local->lt($start) || $local->gte($start->addDays(2))) {
            throw new RequestRejected('La hora debe corresponder a la fecha laboral que se corrige (o a la madrugada siguiente).');
        }
        if ($local->isFuture()) {
            throw new RequestRejected('La checada no puede estar en el futuro.');
        }

        return $local->utc();
    }
}
