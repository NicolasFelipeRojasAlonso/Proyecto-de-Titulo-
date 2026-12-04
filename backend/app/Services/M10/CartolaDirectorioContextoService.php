<?php

namespace App\Services\M10;

use App\Models\Socio;
use App\Models\User;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class CartolaDirectorioContextoService
{
    public function __construct(
        private readonly CartolaAccesoM11 $acceso,
    ) {}

    public function obligarSocio(User $actor, int $socioId): Socio
    {
        /** @var Socio|null $socio */
        $socio = Socio::query()->with('user')->find($socioId);
        if ($socio === null) {
            throw new NotFoundHttpException;
        }

        if ($this->acceso->socioConsultable($actor, $socio)) {
            return $socio;
        }

        if ($this->acceso->tienePermisoCartolaSinAlcance($actor, $socio)) {
            throw new NotFoundHttpException;
        }

        throw new AccessDeniedHttpException('Sin permiso para consultar la cartola de este socio.');
    }

    public function obligarMovimiento(User $actor, Socio $socio): void
    {
        if ($this->acceso->movimientoConsultable($actor, $socio)) {
            return;
        }

        if ($this->acceso->tienePermisoCartolaSinAlcance($actor, $socio)) {
            throw new NotFoundHttpException;
        }

        throw new AccessDeniedHttpException;
    }

    public function obligarRecepcion(User $actor, Socio $socio): void
    {
        if ($this->acceso->recepcionConsultable($actor, $socio)) {
            return;
        }

        throw new AccessDeniedHttpException;
    }

    public function obligarColilla(User $actor, Socio $socio): void
    {
        if ($this->acceso->colillaDescargable($actor, $socio)) {
            return;
        }

        throw new AccessDeniedHttpException;
    }
}