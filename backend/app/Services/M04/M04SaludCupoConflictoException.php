<?php

namespace App\Services\M04;

use Exception;

final class M04SaludCupoConflictoException extends Exception
{
    /**
     * @param  array<string, mixed>  $datosActualizados
     */
    public function __construct(
        public readonly string $codigo,
        string $mensaje,
        public readonly array $datosActualizados = [],
    ) {
        parent::__construct($mensaje);
    }
}