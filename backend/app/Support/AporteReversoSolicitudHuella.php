<?php

namespace App\Support;

final class AporteReversoSolicitudHuella
{
    public static function calcular(
        int $versionEsperada,
        string $motivo,
        int $documentoId,
        string $fechaEfectiva,
    ): string {
        return hash('sha256', json_encode([
            'version_esperada' => $versionEsperada,
            'motivo' => trim($motivo),
            'documento_id' => $documentoId,
            'fecha_efectiva' => $fechaEfectiva,
        ], JSON_THROW_ON_ERROR));
    }
}