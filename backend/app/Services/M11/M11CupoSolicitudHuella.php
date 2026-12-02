<?php

namespace App\Services\M11;

final class M11CupoSolicitudHuella
{
    /**
     * @param  list<string>  $rolesCodigos
     */
    public static function asignar(
        int $versionControl,
        int $usuarioId,
        string $desdeAt,
        ?string $hastaAt,
        ?int $evidenciaId,
        string $motivo,
    ): string {
        return hash('sha256', json_encode([
            'asignar',
            $versionControl,
            $usuarioId,
            $desdeAt,
            $hastaAt,
            $evidenciaId,
            $motivo,
        ], JSON_THROW_ON_ERROR));
    }

    /**
     * @param  list<string>  $rolesCodigos
     */
    public static function habilitar(
        int $versionControl,
        int $ocupacionId,
        array $rolesCodigos,
        string $motivo,
        ?int $evidenciaId,
    ): string {
        sort($rolesCodigos);

        return hash('sha256', json_encode([
            'habilitar',
            $versionControl,
            $ocupacionId,
            $rolesCodigos,
            $motivo,
            $evidenciaId,
        ], JSON_THROW_ON_ERROR));
    }

    public static function suspender(
        int $versionControl,
        int $ocupacionId,
        string $motivo,
        ?int $evidenciaId,
    ): string {
        return hash('sha256', json_encode([
            'suspender',
            $versionControl,
            $ocupacionId,
            $motivo,
            $evidenciaId,
        ], JSON_THROW_ON_ERROR));
    }

    public static function revocar(
        int $versionControl,
        int $ocupacionId,
        string $motivo,
        ?int $evidenciaId,
    ): string {
        return hash('sha256', json_encode([
            'revocar',
            $versionControl,
            $ocupacionId,
            $motivo,
            $evidenciaId,
        ], JSON_THROW_ON_ERROR));
    }

    public static function transferirPresidencia(
        int $versionControl,
        int $usuarioSucesorId,
        int $evidenciaId,
        string $motivo,
    ): string {
        return hash('sha256', json_encode([
            'presidencia_transferir',
            $versionControl,
            $usuarioSucesorId,
            $evidenciaId,
            $motivo,
        ], JSON_THROW_ON_ERROR));
    }
}