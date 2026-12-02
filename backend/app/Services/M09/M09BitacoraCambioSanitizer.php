<?php

namespace App\Services\M09;

final class M09BitacoraCambioSanitizer
{
    /** @var array<string, list<string>> */
    private const PERMITIDOS = [
        'PAGO_ACREDITADO' => ['solicitud_folio', 'pago_id', 'monto_clp', 'medio', 'fecha_pago', 'movimiento_financiero_id'],
        'PAGO_RECTIFICADO' => ['solicitud_folio', 'pago_id', 'monto_clp', 'movimiento_financiero_id', 'contramovimiento_id', 'causal'],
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
        unset($out['referencia']);

        return $out;
    }
}