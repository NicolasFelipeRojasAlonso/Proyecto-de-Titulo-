<?php

namespace App\Services\M04;

final class M04BitacoraCambioSanitizer
{
    /** @var array<string, list<string>> */
    private const PERMITIDOS = [
        'CUPO_CONSUMIDO' => ['anio', 'monto_clp', 'saldo_resultante', 'solicitud_folio', 'pago_id', 'cupo_movimiento_id'],
        'CUPO_RESERVADO' => ['anio', 'gasto_declarado_clp', 'monto_reservado_clp', 'recorte_rn07', 'solicitud_folio', 'reserva_id'],
        'CUPO_RESERVA_LIBERADA' => ['anio', 'monto_liberado_clp', 'solicitud_folio', 'reserva_id', 'motivo'],
        'CUPO_RESTITUIDO' => ['anio', 'monto_clp', 'solicitud_folio', 'cupo_movimiento_id', 'rectificacion_id'],
    ];

    /**
     * @param  array<string, mixed>  $cambio
     * @return array<string, mixed>
     */
    public function paraBitacora(string $accion, array $cambio): array
    {
        $permitidos = self::PERMITIDOS[$accion] ?? [];
        $out = [];
        foreach ($permitidos as $clave) {
            if (array_key_exists($clave, $cambio)) {
                $out[$clave] = $cambio[$clave];
            }
        }

        return $out;
    }
}