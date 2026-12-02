<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/** Una checada que no se registra, con el mensaje que ve el empleado en el reloj (SPEC-05 RF-CHK-09/10). */
final class PunchRejected extends RuntimeException
{
    public function __construct(string $message, public readonly int $status = 422, public readonly string $reason = 'rejected')
    {
        parent::__construct($message);
    }
}
