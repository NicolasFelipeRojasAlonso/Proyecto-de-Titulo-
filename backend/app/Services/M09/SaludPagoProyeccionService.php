<?php

namespace App\Services\M09;

use App\Enums\EstadoRecepcionPago;
use App\Models\Pago;
use App\Models\Socio;

final class SaludPagoProyeccionService
{
    /**
     * @return array<string, mixed>|null
     */
    public function pagoParaSocio(Socio $socio, string $cartolaMovimientoId): ?array
    {
        $pago = Pago::query()
            ->where('cartola_movimiento_id', $cartolaMovimientoId)
            ->whereHas('solicitud', fn ($q) => $q->where('socio_id', $socio->id))
            ->with(['solicitud', 'movimientoFinanciero'])
            ->first();

        if ($pago === null) {
            return null;
        }

        return $this->mapearPagoSalud($pago);
    }

    /**
     * @return array<string, mixed>
     */
    public function recepcion(Pago $pago): array
    {
        $estado = $pago->estado_recepcion;

        if ($estado === null) {
            return [
                'estado_codigo' => null,
                'estado_etiqueta' => 'Sin registro disponible',
                'puede_confirmar' => false,
                'colilla_disponible' => false,
            ];
        }

        $enum = EstadoRecepcionPago::tryFrom($estado);

        return [
            'estado_codigo' => $estado,
            'estado_etiqueta' => match ($enum) {
                EstadoRecepcionPago::NoAplica => 'No aplica',
                EstadoRecepcionPago::Pendiente => 'Pendiente',
                EstadoRecepcionPago::Confirmada => 'Recepción confirmada',
                EstadoRecepcionPago::Invalidada => 'Invalidada',
                EstadoRecepcionPago::Revertida => 'Pago revertido',
                default => 'Sin registro disponible',
            },
            'puede_confirmar' => false,
            'colilla_disponible' => $enum === EstadoRecepcionPago::Confirmada
                && $pago->colilla_documento_id !== null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function mapearPagoSalud(Pago $pago): array
    {
        $solicitud = $pago->solicitud;
        $anioCupo = (int) $solicitud->fecha_prestacion->year;

        return [
            'movimiento_id' => $pago->cartola_movimiento_id,
            'tipo_origen' => 'salud',
            'folio' => $solicitud->folio,
            'concepto' => 'Reembolso de salud',
            'fecha_efectiva' => $pago->fecha_pago->toDateString(),
            'medio' => $pago->medio,
            'referencia' => $pago->referencia,
            'importe_clp' => (int) $pago->monto,
            'estado_pago' => $pago->estado_recepcion === EstadoRecepcionPago::Revertida->value ? 'REVERTIDO' : 'VIGENTE',
            'pago_id' => $pago->id,
            'anio_cupo' => $anioCupo,
            'movimiento_financiero_id' => $pago->movimiento_financiero_id,
            'recepcion' => $this->recepcion($pago),
        ];
    }
}