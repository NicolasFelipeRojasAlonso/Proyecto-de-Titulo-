<?php

namespace App\Support;

final class M06BonosOperativo
{
    public static function disponible(): bool
    {
        if (! app()->environment(['local', 'testing'])) {
            return filter_var(config('bienestar.bonos_masivos.habilitados'), FILTER_VALIDATE_BOOL);
        }

        return filter_var(
            config('bienestar.bonos_masivos.habilitados', true),
            FILTER_VALIDATE_BOOL,
        );
    }
}