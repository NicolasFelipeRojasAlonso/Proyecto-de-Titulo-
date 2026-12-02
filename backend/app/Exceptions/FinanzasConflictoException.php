<?php

namespace App\Exceptions;

use Exception;

final class FinanzasConflictoException extends Exception
{
    public function __construct(
        public readonly string $codigo,
        string $mensaje,
    ) {
        parent::__construct($mensaje);
    }
}