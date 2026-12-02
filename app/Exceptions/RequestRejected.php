<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/** Una acción de negocio no procede (saldo insuficiente, traslape, solicitud ya resuelta…). El mensaje se muestra al usuario. */
final class RequestRejected extends RuntimeException {}
