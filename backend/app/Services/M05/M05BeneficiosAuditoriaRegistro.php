<?php

namespace App\Services\M05;

use App\Services\M12\M12BitacoraEscritor;

final class M05BeneficiosAuditoriaRegistro
{
    public function __construct(
        private readonly M12BitacoraEscritor $m12,
    ) {}

    /**
     * @param  array<string, mixed>  $detalle
     */
    public function solicitudEnviada(
        int $actorId,
        int $solicitudId,
        string $folio,
        array $detalle,
        string $operacionId,
    ): void {
        $this->m12->agregarDesdeM05(
            'SOLICITUD_ENVIADA',
            $actorId,
            array_merge($detalle, ['folio' => $folio]),
            'beneficio_solicitud',
            (string) $solicitudId,
            $operacionId,
        );
    }

    /**
     * @param  array<string, mixed>  $detalle
     */
    public function resolucion(
        string $accionM12,
        int $actorId,
        int $solicitudId,
        array $detalle,
        string $operacionId,
    ): void {
        $this->m12->agregarDesdeM05(
            $accionM12,
            $actorId,
            $detalle,
            'beneficio_solicitud',
            (string) $solicitudId,
            $operacionId,
        );
    }
}