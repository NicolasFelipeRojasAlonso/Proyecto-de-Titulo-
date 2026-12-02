<?php

namespace App\Services\M13;

use App\Enums\AlcanceM11;
use App\Models\Socio;
use App\Models\User;
use App\Services\M10\CartolaAccesoM11;
use App\Services\M11\AutorizacionCapacidadM11;
use App\Support\ReporteCartolaSocioOperativo;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Alcance propio + permiso reportes.reporte.exportar vía política sintética (local/testing).
 */
final class AutorizacionReporteCartolaSocioService
{
    public function __construct(
        private readonly AutorizacionCapacidadM11 $m11,
        private readonly CartolaAccesoM11 $cartolaM10,
    ) {}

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

    public function revalidarPermisoExportacionDirectorio(User $user): void
    {
        if (! $this->politicaDisponible()) {
            throw new HttpException(503, 'Exportación no habilitada en este entorno.');
        }
        if (! $user->esDirectorio()) {
            throw new HttpException(403);
        }
        if (! $this->m11->autorizar($user, 'reportes.reporte.exportar', AlcanceM11::Comite)
            && ! $this->m11->autorizar($user, 'reportes.reporte.exportar', AlcanceM11::Global)) {
            throw new HttpException(403, 'Sin permiso de exportación de reportes.');
        }
    }

    public function revalidarLecturaCartolaDirectorio(User $user, Socio $socio): void
    {
        if (! $this->cartolaM10->socioConsultable($user, $socio)) {
            if ($this->cartolaM10->tienePermisoCartolaSinAlcance($user, $socio)) {
                throw new NotFoundHttpException;
            }
            throw new HttpException(403, 'Sin permiso de lectura de cartola.');
        }
    }

    public function revalidarDescargaDirectorio(User $user, Socio $socio): void
    {
        $this->revalidarPermisoExportacionDirectorio($user);
        $this->revalidarLecturaCartolaDirectorio($user, $socio);
    }
}