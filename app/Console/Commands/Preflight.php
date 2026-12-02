<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Operations\PreflightCheck;
use Illuminate\Console\Command;

/** Lista de verificación de despliegue; termina con error si algo bloquea la liberación. */
final class Preflight extends Command
{
    protected $signature = 'checaturno:preflight';

    protected $description = 'Verifica que el servidor cumple lo necesario para operar ChecaTurno';

    public function handle(PreflightCheck $check): int
    {
        $failed = false;
        foreach ($check->run() as [$status, $text]) {
            match ($status) {
                'ok' => $this->line("<info>[OK]</info>    {$text}"),
                'warn' => $this->line("<comment>[AVISO]</comment> {$text}"),
                'fail' => $this->line("<error>[FALLA]</error>  {$text}"),
            };
            $failed = $failed || $status === 'fail';
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
