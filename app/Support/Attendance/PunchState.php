<?php

declare(strict_types=1);

namespace App\Support\Attendance;

use App\Enums\PunchEvent;
use App\Models\AttendanceRecord;

/** Estado de un empleado frente a la secuencia de checadas (RN-ASI-01). */
final class PunchState
{
    /** @param  list<PunchEvent>  $allowed */
    public function __construct(
        public readonly ?AttendanceRecord $last,
        public readonly bool $open,
        public readonly bool $stale,
        public readonly array $allowed,
        public readonly ?string $workDate,
    ) {}

    public function allows(PunchEvent $event): bool
    {
        return in_array($event, $this->allowed, true);
    }
}
