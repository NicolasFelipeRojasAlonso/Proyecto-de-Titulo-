<?php

namespace App\Services\M11\Cupos;

use App\Models\M11EventoAuditoria;
use App\Services\M12\M12BitacoraEscritor;

final class M11EventoAuditoriaRegistro
{
    public function __construct(
        private readonly M12BitacoraEscritor $m12,
    ) {}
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
        ?string $operacionId = null,
        int $secuencia = 1,
        ?string $correlacionId = null,
    ): void {
        if (self::$falloForzadoPruebas) {
            throw new \RuntimeException('Fallo simulado de auditoría M11.');
        }

        $evento = M11EventoAuditoria::query()->create([
            'codigo' => $codigo,
            'actor_id' => $actorId,
            'cupo_numero' => $cupoNumero,
            'ocupacion_id' => $ocupacionId,
            'version_control' => $versionControl,
            'detalle' => $detalle,
            'created_at' => now('UTC'),
        ]);

        $entidadId = $ocupacionId !== null ? (string) $ocupacionId : ($cupoNumero !== null ? 'cupo:'.$cupoNumero : null);

        $this->m12->agregarDesdeM11(
            $codigo,
            $actorId,
            array_merge($detalle, [
                'cupo_numero' => $cupoNumero,
                'ocupacion_id' => $ocupacionId,
                'version_control' => $versionControl,
            ]),
            'evento_m11',
            $entidadId,
            $operacionId,
            $secuencia,
            $correlacionId,
            (string) $evento->id,
        );
    }
}