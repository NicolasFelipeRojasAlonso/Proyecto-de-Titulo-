<?php

namespace App\Services\M14;

final class M14CalculoPorcentajeService
{
    /**
     * @return array{
     *   base_clp: int,
     *   tasa_pct: string,
     *   importe_exacto_clp: string,
     *   importe_redondeado_clp: int,
     *   redondeo_codigo: string,
     *   base_version_id: int|null,
     *   base_version_numero: int|null,
     *   code?: string
     * }
     */
    public function calcular(
        M14ResolucionVersionService $resolucion,
        string $baseCodigo,
        string $tasaPct,
        ?string $fechaRef = null,
        string $redondeo = 'HALF_UP',
    ): array {
        $versionBase = $resolucion->baseVigentePorCodigo($baseCodigo, $fechaRef);
        if ($versionBase === null) {
            return [
                'base_clp' => 0,
                'tasa_pct' => $tasaPct,
                'importe_exacto_clp' => '0',
                'importe_redondeado_clp' => 0,
                'redondeo_codigo' => $redondeo,
                'base_version_id' => null,
                'base_version_numero' => null,
                'code' => 'BASE_NO_VIGENTE',
            ];
        }

        $datos = json_decode($versionBase->datos, true, 512, JSON_THROW_ON_ERROR);
        $baseClp = (int) ($datos['base_clp'] ?? 0);
        $exacto = bcmul((string) $baseClp, $tasaPct, 8);
        $exacto = bcdiv($exacto, '100', 4);
        $redondeado = match ($redondeo) {
            'HALF_UP' => (int) round((float) $exacto, 0, PHP_ROUND_HALF_UP),
            default => (int) round((float) $exacto),
        };

        return [
            'base_clp' => $baseClp,
            'tasa_pct' => $tasaPct,
            'importe_exacto_clp' => $exacto,
            'importe_redondeado_clp' => $redondeado,
            'redondeo_codigo' => $redondeo,
            'base_version_id' => (int) $versionBase->id,
            'base_version_numero' => (int) $versionBase->numero,
        ];
    }
}