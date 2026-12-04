<?php

namespace App\Services\M14;

use App\Services\M12\M12BitacoraEscritor;

final class M14ConfiguracionAuditoriaRegistro
{
    public function __construct(
        private readonly M12BitacoraEscritor $m12,
    ) {}

    /**
     * @param  array<string, mixed>  $detalle
     */
    public function registrar(
        string $accion,
        int $actorId,
        array $detalle,
        ?string $operacionId = null,
    ): void {
        $this->m12->agregarDesdeM14(
            $accion,
            $actorId,
            $detalle,
            'configuracion_regla',
            isset($detalle['regla_id']) ? (string) $detalle['regla_id'] : null,
            $operacionId,
        );
    }
}