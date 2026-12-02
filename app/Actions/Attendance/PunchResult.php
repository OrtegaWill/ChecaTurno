<?php

declare(strict_types=1);

namespace App\Actions\Attendance;

use App\Models\AttendanceRecord;

/** Resultado de registrar una checada (SPEC-05 RF-CHK-07/08/11). */
final class PunchResult
{
    public function __construct(
        public readonly AttendanceRecord $record,
        public readonly string $firstName,
        public readonly ?int $lateMinutes,
        public readonly bool $replayed,
    ) {}
}
