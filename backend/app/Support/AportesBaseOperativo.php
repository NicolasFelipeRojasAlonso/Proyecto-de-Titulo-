<?php

namespace App\Support;

use App\Services\Aportes\Fuentes\FuenteBaseAporteSynth;

final class AportesBaseOperativo
{
    public static function fuentePermitida(string $fuenteRef): bool
    {
        $soloDesarrollo = config('bienestar.aportes.fuentes_base_solo_desarrollo', []);
        if (in_array($fuenteRef, $soloDesarrollo, true)) {
            return app()->environment(['local', 'testing']);
        }

        return array_key_exists($fuenteRef, config('bienestar.aportes.fuentes_base', []));
    }

    public static function reglaVersionFuente(string $fuenteRef): ?string
    {
        if ($fuenteRef === FuenteBaseAporteSynth::CODIGO) {
            return config('bienestar.aportes.fuentes_base.'.FuenteBaseAporteSynth::CODIGO.'.regla_version');
        }

        return config('bienestar.aportes.fuentes_base.'.$fuenteRef.'.regla_version');
    }
}