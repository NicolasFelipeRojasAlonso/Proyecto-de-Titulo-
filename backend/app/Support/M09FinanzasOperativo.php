<?php

namespace App\Support;

final class M09FinanzasOperativo
{
    public static function disponible(): bool
    {
        if (! app()->environment(['local', 'testing'])) {
            return filter_var(config('bienestar.finanzas.ordenes_pago_habilitadas'), FILTER_VALIDATE_BOOL);
        }

        return filter_var(
            config('bienestar.finanzas.ordenes_pago_habilitadas', true),
            FILTER_VALIDATE_BOOL,
        );
    }
}