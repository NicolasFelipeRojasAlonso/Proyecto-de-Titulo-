<?php

namespace App\Services\M03;

use App\Services\M12\M12BitacoraEscritor;

final class M03CargaVigenciaAuditoriaRegistro
{
    public function __construct(
        private readonly M12BitacoraEscritor $m12,
    ) {}

    /**
     * @param  array<string, mixed>  $detalle
     */
    public function registrar(string $accion, int $actorId, array $detalle, string $entidadId, string $operacionId): void
    {
        $this->m12->agregarDesdeM03(
            $accion,
            $actorId,
            $detalle,
            'carga_familiar',
            $entidadId,
            $operacionId,
        );
    }
}