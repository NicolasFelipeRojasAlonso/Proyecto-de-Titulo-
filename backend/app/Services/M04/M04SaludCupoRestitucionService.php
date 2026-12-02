<?php

namespace App\Services\M04;

use App\Models\CupoMovimiento;
use App\Models\Socio;
use App\Models\Solicitud;
use App\Services\Reembolso\ReglasReembolso;

final class M04SaludCupoRestitucionService
{
    /**
     * Ajuste compensatorio sobre el año de cupo del consumo original (no el año calendario de la fecha efectiva).
     */
    public function registrarAjusteCompensatorio(
        Socio $socio,
        int $anioCupoOriginal,
        int $montoRestituidoClp,
        Solicitud $solicitud,
        int $pagoId,
        ?int $rectificacionId = null,
    ): CupoMovimiento {
        if ($montoRestituidoClp <= 0) {
            throw new \DomainException('El monto a restituir debe ser mayor a cero.');
        }

        $consumo = (int) CupoMovimiento::query()
            ->where('socio_id', $socio->id)
            ->where('anio', $anioCupoOriginal)
            ->sum('monto');

        $nuevoConsumo = max(0, $consumo - $montoRestituidoClp);
        $disponible = max(0, ReglasReembolso::TOPE_ANUAL_CLP - $nuevoConsumo);

        return CupoMovimiento::query()->create([
            'socio_id' => $socio->id,
            'anio' => $anioCupoOriginal,
            'concepto' => "Restitución cupo rectificación solicitud {$solicitud->folio}",
            'medio' => null,
            'referencia' => 'RECT-CUPO-'.$pagoId,
            'monto' => -$montoRestituidoClp,
            'saldo_resultante' => $disponible,
            'solicitud_id' => $solicitud->id,
            'pago_id' => $pagoId,
        ]);
    }
}