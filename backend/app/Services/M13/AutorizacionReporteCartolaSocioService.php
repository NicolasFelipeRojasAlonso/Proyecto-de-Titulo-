<?php

namespace App\Services\M13;

use App\Models\Socio;
use App\Models\User;
use App\Support\ReporteCartolaSocioOperativo;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Alcance propio + permiso reportes.reporte.exportar vía política sintética (local/testing).
 */
final class AutorizacionReporteCartolaSocioService
{
    public function politicaDisponible(): bool
    {
        return ReporteCartolaSocioOperativo::disponible();
    }

    public function socioDesdeSesion(User $user): Socio
    {
        $socio = $user->socio;
        if ($socio === null) {
            throw new HttpException(403);
        }

        return $socio;
    }

    public function revalidarAlcancePropio(User $user, Socio $socio): void
    {
        if ((int) $user->socio?->id !== (int) $socio->id) {
            throw new HttpException(403);
        }
    }

    public function revalidarPermisoExportacion(User $user): void
    {
        if (! $this->politicaDisponible()) {
            throw new HttpException(503, 'Exportación no habilitada en este entorno.');
        }
        if (! $user->socio) {
            throw new HttpException(403);
        }
    }
}