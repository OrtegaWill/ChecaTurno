<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Attendance\EvaluateClosedDays;
use Illuminate\Console\Command;

/** Cierre diario de asistencia (SPEC-06 §4). Se programa cada minuto; es idempotente. */
final class EvaluateAttendance extends Command
{
    protected $signature = 'attendance:evaluate';

    protected $description = 'Evalúa los días laborales ya cerrados y genera las incidencias automáticas';

    public function handle(EvaluateClosedDays $evaluate): int
    {
        $result = $evaluate->handle();
        $this->info("Días evaluados: {$result['days']}. Incidencias nuevas: {$result['incidents']}.");

        return self::SUCCESS;
    }
}
