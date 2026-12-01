<?php

namespace App\Support;

final class AportesOperativo
{
    public static function disponible(): bool
    {
        $flag = config('bienestar.aportes.habilitado');
        if ($flag !== null) {
            return (bool) $flag;
        }

        return app()->environment(['local', 'testing']);
    }

    public static function perfilPermitido(string $perfilCodigo): bool
    {
        $soloDesarrollo = config('bienestar.aportes.perfiles_solo_desarrollo', []);
        if (in_array($perfilCodigo, $soloDesarrollo, true)) {
            return app()->environment(['local', 'testing']);
        }

        return true;
    }
}