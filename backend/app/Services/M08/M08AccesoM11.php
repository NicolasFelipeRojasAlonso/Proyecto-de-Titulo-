<?php

namespace App\Services\M08;

use App\Enums\AlcanceM11;
use App\Models\User;
use App\Services\M11\AutorizacionCapacidadM11;
use App\Support\M08AporteMunicipalOperativo;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class M08AccesoM11
{
    public function __construct(
        private readonly AutorizacionCapacidadM11 $autorizacion,
    ) {}

    public function operativo(): void
    {
        if (! M08AporteMunicipalOperativo::disponible()) {
            throw new HttpException(503, 'Aporte municipal M08 no habilitado en este entorno.');
        }
    }

    public function puedeConsultar(User $user): void
    {
        $this->operativo();
        if ($this->autorizacion->autorizar($user, 'aportes.municipal.consultar', AlcanceM11::Comite)) {
            return;
        }
        if ($this->autorizacion->autorizar($user, 'aportes.padron.consultar', AlcanceM11::Comite)) {
            return;
        }
        throw new HttpException(403);
    }

    public function puedeGenerarPadron(User $user): void
    {
        $this->operativo();
        if ($this->autorizacion->autorizar($user, 'aportes.padron.generar', AlcanceM11::Comite)) {
            return;
        }
        if ($this->autorizacion->autorizar($user, 'aportes.municipal.consultar', AlcanceM11::Comite)) {
            return;
        }
        throw new HttpException(403);
    }

    public function puedeConfirmarPadron(User $user): void
    {
        $this->operativo();
        if ($this->autorizacion->autorizar($user, 'aportes.padron.confirmar', AlcanceM11::Comite)) {
            return;
        }
        throw new HttpException(403);
    }

    public function puedeCalcular(User $user): void
    {
        $this->operativo();
        if ($this->autorizacion->autorizar($user, 'aportes.municipal.calcular', AlcanceM11::Comite)) {
            return;
        }
        if ($this->autorizacion->autorizar($user, 'aportes.municipal.consultar', AlcanceM11::Comite)) {
            return;
        }
        throw new HttpException(403);
    }

    public function puedeGuardarCalculo(User $user): void
    {
        $this->operativo();
        if ($this->autorizacion->autorizar($user, 'aportes.municipal.calcular', AlcanceM11::Comite)) {
            return;
        }
        throw new HttpException(403);
    }

    public function puedeConfirmarCalculo(User $user): void
    {
        $this->operativo();
        if ($this->autorizacion->autorizar($user, 'aportes.municipal.confirmar', AlcanceM11::Comite)) {
            return;
        }
        throw new HttpException(403);
    }

    public function puedeRegistrarRecepcion(User $user): void
    {
        $this->operativo();
        if ($this->autorizacion->autorizar($user, 'aportes.municipal.registrar_recepcion', AlcanceM11::Comite)) {
            return;
        }
        throw new HttpException(403);
    }
}