<?php

namespace App\Support;

/**
 * Política sintética M05: solicitudes de beneficio solo local/testing hasta aprobación municipal.
 */
final class M05BeneficiosOperativo
{
    public static function disponible(): bool
    {
        if (! app()->environment(['local', 'testing'])) {
            return filter_var(config('bienestar.beneficios.solicitudes_habilitadas'), FILTER_VALIDATE_BOOL);
        }

        return filter_var(
            config('bienestar.beneficios.solicitudes_habilitadas', true),
            FILTER_VALIDATE_BOOL,
        );
    }
}