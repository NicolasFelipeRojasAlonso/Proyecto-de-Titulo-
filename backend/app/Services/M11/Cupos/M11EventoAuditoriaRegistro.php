<?php

namespace App\Services\M11\Cupos;

use App\Models\M11EventoAuditoria;

final class M11EventoAuditoriaRegistro
{
    /** @var bool */
    private static bool $falloForzadoPruebas = false;

    public static function forzarFalloEnPruebas(bool $fallo): void
    {
        self::$falloForzadoPruebas = $fallo;
    }

    /**
     * @param  array<string, mixed>  $detalle
     */
    public function registrar(
        string $codigo,
        int $actorId,
        ?int $cupoNumero,
        ?int $ocupacionId,
        ?int $versionControl,
        array $detalle = [],
    ): void {
        if (self::$falloForzadoPruebas) {
            throw new \RuntimeException('Fallo simulado de auditoría M11.');
        }

        M11EventoAuditoria::query()->create([
            'codigo' => $codigo,
            'actor_id' => $actorId,
            'cupo_numero' => $cupoNumero,
            'ocupacion_id' => $ocupacionId,
            'version_control' => $versionControl,
            'detalle' => $detalle,
            'created_at' => now('UTC'),
        ]);
    }
}