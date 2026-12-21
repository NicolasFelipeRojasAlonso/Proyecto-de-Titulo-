<?php

namespace App\Services\M13;

use RuntimeException;

final class ReporteCartolaRevisionObsoletaException extends RuntimeException
{
    public function __construct(
        public readonly ?string $revisionCartola = null,
        public readonly ?string $revisionCartolaAportes = null,
        public readonly ?string $revisionCartolaAyudas = null,
    ) {
        parent::__construct('La cartola cambió; vuelva a solicitar con la revisión vigente.');
    }
}