<?php

namespace App\Services\M01;

final class M01RecuperacionAsistidaHuella
{
    public static function abrirCaso(
        int $titularId,
        int $versionControl,
        int $evidenciaId,
        string $motivo,
    ): string {
        return hash('sha256', json_encode([
            'abrir',
            $titularId,
            $versionControl,
            $evidenciaId,
            $motivo,
        ], JSON_THROW_ON_ERROR));
    }

    public static function resolverCaso(
        int $casoId,
        int $versionControl,
        string $contactoEmail,
    ): string {
        return hash('sha256', json_encode([
            'resolver',
            $casoId,
            $versionControl,
            mb_strtolower(trim($contactoEmail)),
        ], JSON_THROW_ON_ERROR));
    }
}