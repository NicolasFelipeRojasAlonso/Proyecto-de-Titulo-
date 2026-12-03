<?php

namespace App\Services\M15;

use App\Models\PeriodoAporte;

final class M15ConciliacionDiferenciaAvisoService
{
    public function __construct(
        private readonly M15EventoConfirmacionService $eventos,
        private readonly M15AporteConciliacionDestinatariosService $destinatarios,
    ) {}

    public function confirmarSiCorresponde(PeriodoAporte $periodo, int $versionConciliacion, ?int $diferenciaGlobalClp): void
    {
        if ($diferenciaGlobalClp === null || $diferenciaGlobalClp === 0) {
            return;
        }

        $periodoYm = $periodo->periodo->format('Y-m');
        foreach ($this->destinatarios->destinatariosAdministrativos() as $admin) {
            $eventoId = hash('sha256', 'M15|CONCILIACION_DIFERENCIA|'.$periodo->id.'|'.$versionConciliacion.'|u:'.$admin->id);
            $this->eventos->confirmarEnTransaccion(
                productor: 'M07',
                tipoEvento: 'CONCILIACION_DIFERENCIA_GLOBAL',
                eventoId: $eventoId,
                entidadTipo: 'periodo_aporte',
                entidadRef: (string) $periodo->id,
                payload: [
                    'destinatario_user_id' => (int) $admin->id,
                    'contexto' => 'directorio',
                    'periodo' => $periodoYm,
                    'diferencia_global_clp' => $diferenciaGlobalClp,
                    'version_conciliacion' => $versionConciliacion,
                ],
                correlacionId: $periodoYm,
            );
        }
    }
}