<?php

namespace App\Support;

final class FinanzasReversoSolicitudHuella
{
    public static function calcular(
        int $versionExpediente,
        int $versionFinanciera,
        string $causal,
        string $motivo,
        int $documentoId,
        string $fechaEfectiva,
    ): string {
        return hash('sha256', implode('|', [
            $versionExpediente,
            $versionFinanciera,
            $causal,
            $motivo,
            $documentoId,
            $fechaEfectiva,
        ]));
    }
}