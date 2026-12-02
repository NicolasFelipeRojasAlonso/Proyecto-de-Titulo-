<?php

namespace App\Services\M10;

use App\Services\M12\M12BitacoraEscritor;

final class M10EventoAuditoriaRegistro
{
    public function __construct(
        private readonly M12BitacoraEscritor $m12,
    ) {}

    /**
     * @param  array<string, mixed>  $cambio
     */
    public function registrarDescargaColilla(
        int $actorId,
        string $cartolaMovimientoId,
        int $pagoId,
        ?string $operacionId = null,
    ): void {
        $operacionId ??= hash('sha256', 'M10|COLILLA_DESCARGADA|'.$cartolaMovimientoId.'|'.$actorId);

        $this->m12->agregarDesdeM10(
            'COLILLA_DESCARGADA',
            $actorId,
            [
                'movimiento_id' => $cartolaMovimientoId,
                'pago_id' => $pagoId,
            ],
            'pago',
            (string) $pagoId,
            $operacionId,
            1,
            $operacionId,
            'pago:'.$pagoId,
        );
    }
}