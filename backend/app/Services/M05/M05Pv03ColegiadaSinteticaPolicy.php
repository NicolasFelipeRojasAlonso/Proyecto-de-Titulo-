<?php

namespace App\Services\M05;

final class M05Pv03ColegiadaSinteticaPolicy
{
    public const MODALIDAD_INDIVIDUAL = 'INDIVIDUAL';

    public const MODALIDAD_COLEGIADA_SYNTH = 'COLEGIADA_SYNTH';

    /**
     * @return array{
     *     habilitada: bool,
     *     productiva_pendiente: bool,
     *     quorum_favorables: int,
     *     evidencia_acta_id: int,
     *     beneficios_colegiados: list<string>
     * }
     */
    public function config(): array
    {
        $m05 = config('bienestar.m05', []);

        return [
            'habilitada' => (bool) ($m05['pv03_colegiada_sintetica'] ?? false),
            'productiva_pendiente' => (bool) ($m05['pv03_colegiada_productiva_pendiente'] ?? true),
            'quorum_favorables' => max(1, (int) ($m05['pv03_quorum_favorables_synth'] ?? 2)),
            'evidencia_acta_id' => (int) ($m05['pv03_evidencia_acta_id'] ?? 100),
            'beneficios_colegiados' => is_array($m05['pv03_beneficios_colegiados_synth'] ?? null)
                ? array_values($m05['pv03_beneficios_colegiados_synth'])
                : ['ESCOLARIDAD'],
        ];
    }

    public function modalidadParaBeneficio(string $beneficioCodigo): string
    {
        $cfg = $this->config();
        if (! $cfg['habilitada']) {
            return self::MODALIDAD_INDIVIDUAL;
        }
        if (in_array($beneficioCodigo, $cfg['beneficios_colegiados'], true)) {
            return self::MODALIDAD_COLEGIADA_SYNTH;
        }

        return self::MODALIDAD_INDIVIDUAL;
    }

    public function requiereQuorum(string $modalidad): bool
    {
        return $modalidad === self::MODALIDAD_COLEGIADA_SYNTH && $this->config()['habilitada'];
    }
}