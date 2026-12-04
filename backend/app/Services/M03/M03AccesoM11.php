<?php

namespace App\Services\M03;

use App\Enums\AlcanceM11;
use App\Models\User;
use App\Services\M11\AutorizacionCapacidadM11;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class M03AccesoM11
{
    public function __construct(
        private readonly AutorizacionCapacidadM11 $autorizacion,
    ) {}

    public function puedeConsultarVigencia(User $actor): void
    {
        if (! $this->autorizacion->autorizar($actor, 'cargas.vigencia.consultar', AlcanceM11::Comite)) {
            throw new HttpException(403);
        }
    }

    public function puedeResolverVigencia(User $actor): void
    {
        if (! $this->autorizacion->autorizar($actor, 'cargas.vigencia.resolver', AlcanceM11::Comite)) {
            throw new HttpException(403);
        }
    }

    public function puedeMaterializarAlta(User $actor): void
    {
        if (! $this->autorizacion->autorizar($actor, 'cargas.alta.materializar', AlcanceM11::Comite)) {
            throw new HttpException(403);
        }
    }

    public function puedeRectificarRun(User $actor): void
    {
        if (! $this->autorizacion->autorizar($actor, 'cargas.identidad.rectificar', AlcanceM11::Comite)) {
            throw new HttpException(403);
        }
    }
}