<?php

namespace App\Services\M02;

use App\Models\SolicitudIncorporacion;
use App\Services\M15\M15EventoConfirmacionService;

final class M02IncorporacionRechazoAvisoService
{
    public function __construct(
        private readonly M15EventoConfirmacionService $m15Eventos,
    ) {}

    public function confirmarEnTransaccion(SolicitudIncorporacion $solicitud, string $causal): void
    {
        $causalLimpia = trim($causal);
        $eventoId = hash('sha256', 'M15|INCORPORACION_RECHAZADA|solicitud:'.$solicitud->id);

        $this->m15Eventos->confirmarEnTransaccion(
            productor: 'M02',
            tipoEvento: 'INCORPORACION_RECHAZADA',
            eventoId: $eventoId,
            entidadTipo: 'solicitud_incorporacion',
            entidadRef: (string) $solicitud->folio,
            payload: [
                'destinatario_user_id' => (int) $solicitud->user_id,
                'contexto' => 'socio',
                'folio' => $solicitud->folio,
                'causal' => $causalLimpia,
            ],
        );
    }
}