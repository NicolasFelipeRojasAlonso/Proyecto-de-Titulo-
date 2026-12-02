<?php

namespace App\Support;

/**
 * Política sintética M13: exportación cartola propia solo local/testing hasta aprobación municipal.
 */
final class ReporteCartolaSocioOperativo
{
    public static function disponible(): bool
    {
        if (! app()->environment(['local', 'testing'])) {
            return filter_var(config('bienestar.reportes.cartola_socio_habilitada'), FILTER_VALIDATE_BOOL);
        }

        return filter_var(
            config('bienestar.reportes.cartola_socio_habilitada', true),
            FILTER_VALIDATE_BOOL,
        );
    }
}