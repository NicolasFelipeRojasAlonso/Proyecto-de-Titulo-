<?php

namespace App\Exceptions;

use RuntimeException;

final class M01LimitadorIndisponibleException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('El limitador de acceso no está disponible.');
    }
}