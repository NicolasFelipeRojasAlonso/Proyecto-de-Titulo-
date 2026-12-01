<?php

namespace App\Support;

final class ComprobanteCargaOperativo
{
    public static function disponible(): bool
    {
        $flag = config('bienestar.aportes.carga_comprobantes_habilitada');
        if ($flag !== null) {
            return (bool) $flag;
        }

        return AportesOperativo::disponible() && app()->environment(['local', 'testing']);
    }
}