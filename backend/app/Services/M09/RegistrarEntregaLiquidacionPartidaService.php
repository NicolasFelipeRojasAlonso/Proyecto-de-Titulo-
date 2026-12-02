<?php

namespace App\Services\M09;

use App\Models\M06Liquidacion;
use App\Models\M06LiquidacionPartida;
use App\Models\M09EntregaBeneficio;

final class RegistrarEntregaLiquidacionPartidaService
{
    public function registrarSiAusente(
        M06Liquidacion $liquidacion,
        M06LiquidacionPartida $partida,
    ): M09EntregaBeneficio {
        if ($partida->m09_entrega_id !== null) {
            return M09EntregaBeneficio::query()->findOrFail((int) $partida->m09_entrega_id);
        }

        $existente = M09EntregaBeneficio::query()
            ->where('liquidacion_partida_id', $partida->id)
            ->first();
        if ($existente !== null) {
            $partida->m09_entrega_id = $existente->id;
            $partida->save();

            return $existente;
        }

        $folio = sprintf('M06-LIQ-%d-P%d', $liquidacion->id, $partida->id);
        $clave = hash('sha256', 'M06|ENTREGA|'.$partida->id);

        $entrega = M09EntregaBeneficio::query()->create([
            'beneficio_solicitud_id' => null,
            'liquidacion_partida_id' => $partida->id,
            'socio_id' => $partida->socio_id,
            'origen_modulo' => 'M06',
            'origen_folio' => $folio,
            'importe_clp' => (int) $partida->importe_clp,
            'estado' => 'PENDIENTE_M09',
            'idempotency_key' => $clave,
            'payload' => [
                'liquidacion_id' => (int) $liquidacion->id,
                'revision_id' => (int) $partida->revision_id,
                'liquidacion_partida_id' => (int) $partida->id,
                'beneficio_codigo' => $liquidacion->beneficio_codigo,
                'periodo_clave' => $liquidacion->periodo_clave,
                'evidencia_acta_id' => $liquidacion->evidencia_acuerdo_id,
            ],
            'creada_at' => now('UTC'),
        ]);

        $partida->m09_entrega_id = $entrega->id;
        $partida->save();

        return $entrega;
    }
}