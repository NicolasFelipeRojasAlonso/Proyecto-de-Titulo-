<?php

namespace App\Support;

final class ComprobanteCargaOperativo
{
    public static function disponible(): bool
    {
        // PENDIENTE_M11: política aprobada de comprobantes en producción.
        if (app()->environment('production')) {
            return false;
        }

        $flag = config('bienestar.aportes.carga_comprobantes_habilitada');
        if ($flag !== null) {
            return (bool) $flag;
        }

        return AportesOperativo::disponible() && app()->environment(['local', 'testing']);
    }
}