<?php

namespace App\Services\Finanzas;

use App\Models\FinanzasRectificacionReembolso;
use App\Models\User;
use App\Services\M04\M04BitacoraCambioSanitizer;
use App\Services\M09\M09BitacoraCambioSanitizer;
use App\Services\M12\M12BitacoraEscritor;

final class FinanzasRectificacionReembolsoBitacoraRegistro
{
    public function __construct(
        private readonly M12BitacoraEscritor $m12,
        private readonly M09BitacoraCambioSanitizer $m09Sanitizer,
        private readonly M04BitacoraCambioSanitizer $m04Sanitizer,
    ) {}

    public function registrarRectificacion(
        FinanzasRectificacionReembolso $rectificacion,
        User $actor,
        string $operacionId,
    ): void {
        $cambioM09 = $this->m09Sanitizer->paraBitacora('PAGO_RECTIFICADO', [
            'pago_id' => $rectificacion->pago_id,
            'solicitud_folio' => $rectificacion->solicitud->folio,
            'movimiento_financiero_id' => $rectificacion->movimiento_financiero_id,
            'contramovimiento_id' => $rectificacion->contramovimiento_id,
            'causal' => $rectificacion->causal,
            'monto_clp' => (int) $rectificacion->pago->monto,
        ]);

        $this->m12->agregarDesdeM09(
            'PAGO_RECTIFICADO',
            $actor->id,
            $cambioM09,
            'finanzas_rectificacion_reembolso',
            (string) $rectificacion->id,
            $operacionId,
            1,
            $operacionId,
            'finanzas_rectificacion:'.$rectificacion->id,
        );

        if ($rectificacion->restituyo_cupo && $rectificacion->cupo_ajuste_id !== null) {
            $cambioM04 = $this->m04Sanitizer->paraBitacora('CUPO_RESTITUIDO', [
                'anio' => (int) $rectificacion->anio_cupo_restituido,
                'monto_clp' => (int) $rectificacion->pago->monto,
                'solicitud_folio' => $rectificacion->solicitud->folio,
                'cupo_movimiento_id' => $rectificacion->cupo_ajuste_id,
                'rectificacion_id' => $rectificacion->id,
            ]);

            $this->m12->agregarDesdeM04(
                'CUPO_RESTITUIDO',
                $actor->id,
                $cambioM04,
                'cupo_movimiento',
                (string) $rectificacion->cupo_ajuste_id,
                $operacionId,
                2,
                $operacionId,
                'cupo_movimiento:'.$rectificacion->cupo_ajuste_id,
            );
        }
    }
}