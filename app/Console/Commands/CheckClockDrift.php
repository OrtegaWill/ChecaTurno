<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * RN-TIE-01 / RF-CHK-17: compara la hora del servidor con la cabecera `Date` de una fuente externa.
 * Con más de 60 s de desviación registra `CLOCK_DRIFT` (alerta administrativa en el dashboard).
 * Si el hosting bloquea salidas externas, se omite sin error.
 */
final class CheckClockDrift extends Command
{
    protected $signature = 'clock:check-drift';

    protected $description = 'Compara la hora del servidor con una referencia externa';

    public function handle(): int
    {
        try {
            $header = Http::timeout(5)->head((string) config('services.time_reference_url', 'https://www.google.com'))->header('Date');
        } catch (Throwable) {
            $this->warn('Sin acceso a la referencia de hora; se omite.');

            return self::SUCCESS;
        }

        if ($header === '' || $header === null) {
            $this->warn('La referencia no devolvió fecha; se omite.');

            return self::SUCCESS;
        }

        $drift = abs(CarbonImmutable::now()->getTimestamp() - CarbonImmutable::parse($header)->getTimestamp());
        if ($drift > 60) {
            Audit::security('CLOCK_DRIFT', null, "Desviación de {$drift} s frente a la referencia");
            $this->error("Desviación de {$drift} s.");

            return self::FAILURE;
        }

        $this->info("Desviación de {$drift} s.");

        return self::SUCCESS;
    }
}
