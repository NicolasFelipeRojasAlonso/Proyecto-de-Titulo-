<?php

namespace App\Exceptions;

class AporteConflictoException extends \RuntimeException
{
    public function __construct(
        public readonly string $codigo,
        string $message,
    ) {
        parent::__construct($message);
    }
}