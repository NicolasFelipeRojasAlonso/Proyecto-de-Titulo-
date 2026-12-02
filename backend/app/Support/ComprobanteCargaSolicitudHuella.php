<?php

namespace App\Support;

use App\Enums\TipoComprobanteFinancieroM07;

final class ComprobanteCargaSolicitudHuella
{
    public const ACCION_IDEMPOTENCIA = 'COMPROBANTE_CARGAR';

    public static function calcular(
        int $periodoAporteId,
        TipoComprobanteFinancieroM07 $tipo,
        string $archivoSha256,
    ): string {
        $payload = [
            'periodo_aporte_id' => $periodoAporteId,
            'tipo' => $tipo->value,
            'archivo_sha256' => strtolower($archivoSha256),
        ];
        ksort($payload);

        return hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));
    }
}