<?php

namespace App\Services\M11;

final class M11DelegacionSolicitudHuella
{
    public static function otorgar(
        int $versionControl,
        int $ocupacionDestinoId,
        string $permisoCodigo,
        string $alcance,
        string $desdeAt,
        string $hastaAt,
        int $evidenciaId,
        string $motivo,
    ): string {
        return hash('sha256', json_encode([
            'delegacion_otorgar',
            $versionControl,
            $ocupacionDestinoId,
            $permisoCodigo,
            $alcance,
            $desdeAt,
            $hastaAt,
            $evidenciaId,
            $motivo,
        ], JSON_THROW_ON_ERROR));
    }

    public static function revocar(int $versionControl, int $delegacionId, string $motivo): string
    {
        return hash('sha256', json_encode([
            'delegacion_revocar',
            $versionControl,
            $delegacionId,
            $motivo,
        ], JSON_THROW_ON_ERROR));
    }
}