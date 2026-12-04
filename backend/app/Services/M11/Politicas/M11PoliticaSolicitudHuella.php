<?php

namespace App\Services\M11\Politicas;

final class M11PoliticaSolicitudHuella
{
    public static function crearBorrador(int $versionControl, string $motivo): string
    {
        return hash('sha256', json_encode([
            'politica_borrador',
            $versionControl,
            $motivo,
        ], JSON_THROW_ON_ERROR));
    }

    public static function publicar(int $versionControl, int $politicaId, int $revision, int $evidenciaId, string $motivo): string
    {
        return hash('sha256', json_encode([
            'politica_publicar',
            $versionControl,
            $politicaId,
            $revision,
            $evidenciaId,
            $motivo,
        ], JSON_THROW_ON_ERROR));
    }
}