<?php

namespace App\Services\M07;

use RuntimeException;

final class CartolaRevisionObsoletaException extends RuntimeException
{
    public function __construct(
        public readonly string $revisionActual,
    ) {
        parent::__construct('La cartola fue actualizada. Recargue desde la primera página.');
    }
}