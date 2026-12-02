<?php

namespace App\Services\Reembolso;

use App\Models\CupoMovimiento;
use App\Models\Solicitud;
use App\Models\Pago;
use App\Models\User;
use App\Services\M04\M04BitacoraCambioSanitizer;
use App\Services\M09\M09BitacoraCambioSanitizer;
use App\Services\M12\M12BitacoraEscritor;

final class ReembolsoPagoBitacoraRegistro
{
    public function __construct(
        private readonly M12BitacoraEscritor $m12,
        private readonly M09BitacoraCambioSanitizer $m09Sanitizer,
        private readonly M04BitacoraCambioSanitizer $m04Sanitizer,
    ) {}

    public function registrarPagoAcreditadoYCupo(
        Solicitud $solicitud,
        Pago $pago,
        CupoMovimiento $cupoMovimiento,
        User $actor,
    ): void {
        $operacionId = hash('sha256', 'M09|PAGO_ACREDITADO|pago:'.$pago->id);
        $correlacionId = $operacionId;

        $cambioPago = $this->m09Sanitizer->paraBitacora('PAGO_ACREDITADO', [
            'solicitud_folio' => $solicitud->folio,
            'pago_id' => $pago->id,
            'monto_clp' => (int) $pago->monto,
            'medio' => $pago->medio,
            'fecha_pago' => $pago->fecha_pago?->toDateString(),
            'movimiento_financiero_id' => $pago->movimiento_financiero_id,
        ]);

        $this->m12->agregarDesdeM09(
            'PAGO_ACREDITADO',
            $actor->id,
            $cambioPago,
            'solicitud_pago',
            (string) $pago->id,
            $operacionId,
            1,
            $correlacionId,
            'solicitud_pago:'.$pago->id,
        );

        $cambioCupo = $this->m04Sanitizer->paraBitacora('CUPO_CONSUMIDO', [
            'anio' => (int) $cupoMovimiento->anio,
            'monto_clp' => (int) $cupoMovimiento->monto,
            'saldo_resultante' => (int) $cupoMovimiento->saldo_resultante,
            'solicitud_folio' => $solicitud->folio,
            'pago_id' => $pago->id,
            'cupo_movimiento_id' => $cupoMovimiento->id,
        ]);

        $this->m12->agregarDesdeM04(
            'CUPO_CONSUMIDO',
            $actor->id,
            $cambioCupo,
            'cupo_movimiento',
            (string) $cupoMovimiento->id,
            $operacionId,
            2,
            $correlacionId,
            'cupo_movimiento:'.$cupoMovimiento->id,
        );
    }
}