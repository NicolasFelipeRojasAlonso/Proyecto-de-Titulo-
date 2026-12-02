<?php

namespace App\Services\M04;

final class M04BitacoraCambioSanitizer
{
    /** @var array<string, list<string>> */
    private const PERMITIDOS = [
        'CUPO_CONSUMIDO' => ['anio', 'monto_clp', 'saldo_resultante', 'solicitud_folio', 'pago_id', 'cupo_movimiento_id'],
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