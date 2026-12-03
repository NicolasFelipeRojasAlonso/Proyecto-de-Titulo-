<?php

namespace App\Services\M15;

use App\Models\ReporteSocioSolicitud;
use App\Models\Socio;

final class M15CartolaReporteListoAvisoService
{
    public function __construct(
        private readonly M15EventoConfirmacionService $eventos,
    ) {}

    public function confirmarEnTransaccion(ReporteSocioSolicitud $solicitud): void
    {
        $socio = Socio::query()->find($solicitud->socio_id);
        if ($socio === null) {
            return;
        }

        $eventoId = hash('sha256', 'M15|REPORTE_CARTOLA_LISTO|'.$solicitud->public_id);
        $this->eventos->confirmarEnTransaccion(
            productor: 'M13',
            tipoEvento: 'REPORTE_CARTOLA_LISTO',
            eventoId: $eventoId,
            entidadTipo: 'reporte_socio_solicitud',
            entidadRef: $solicitud->public_id,
            payload: [
                'destinatario_user_id' => (int) $socio->user_id,
                'contexto' => 'socio',
                'reporte_public_id' => $solicitud->public_id,
                'tipo_reporte' => $solicitud->tipo->value,
                'anio' => (int) $solicitud->anio,
            ],
        );
    }
}