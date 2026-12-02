<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CorrectionType;
use App\Enums\PunchEvent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Corrección auditable de una checada (SPEC-06 §7). La checada original no se modifica: una corrección
 * aprobada de tipo VOID o REPLACEMENT la deja de contar como efectiva (ver `AttendanceRecord::scopeEffective`).
 */
class AttendanceCorrection extends Model
{
    public const PENDING = 'PENDING';

    public const APPROVED = 'APPROVED';

    public const REJECTED = 'REJECTED';

    protected $guarded = [];

    /** @return array<string, mixed> */
    protected function casts(): array
    {
        return [
            'work_date' => 'date:Y-m-d',
            'correction_type' => CorrectionType::class,
            'proposed_event_type' => PunchEvent::class,
            'proposed_recorded_at' => 'datetime',
            'approved_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** @return BelongsTo<AttendanceRecord, $this> */
    public function record(): BelongsTo
    {
        return $this->belongsTo(AttendanceRecord::class, 'attendance_record_id');
    }

    /** @return BelongsTo<AttendanceRecord, $this> */
    public function resultingRecord(): BelongsTo
    {
        return $this->belongsTo(AttendanceRecord::class, 'resulting_record_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by_user_id');
    }

    public function isPending(): bool
    {
        return $this->status === self::PENDING;
    }
}
