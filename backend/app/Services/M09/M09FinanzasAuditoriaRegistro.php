<?php

namespace App\Services\M09;

use App\Services\M12\M12BitacoraEscritor;

final class M09FinanzasAuditoriaRegistro
{
    public function __construct(
        private readonly M12BitacoraEscritor $m12,
    ) {}

    /**
     * @param  array<string, mixed>  $detalle
     */
    public function registrar(string $accion, int $actorId, array $detalle, ?string $entidadId, string $operacionId): void
    {
        $this->m12->agregarDesdeM09(
            $accion,
            $actorId,
            $detalle,
            'orden_pago',
            $entidadId,
            $operacionId,
        );
    }
}