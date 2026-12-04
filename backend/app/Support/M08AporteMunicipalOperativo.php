<?php

namespace App\Support;

final class M08AporteMunicipalOperativo
{
    public static function disponible(): bool
    {
        return (bool) config('bienestar.m08.habilitado', true)
            && app()->environment(['local', 'testing']);
    }

    public static function factorUtm(): string
    {
        return (string) config('bienestar.m08.factor_utm', '4');
    }

    public static function fechaCorteParaAnio(int $anioPresupuestario): string
    {
        return sprintf('%d-12-31', $anioPresupuestario - 1);
    }
}