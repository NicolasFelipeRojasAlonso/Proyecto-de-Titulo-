<?php

namespace App\Services\M06;

use App\Enums\AlcanceM11;
use App\Models\User;
use App\Services\M11\AutorizacionCapacidadM11;
use App\Support\M06BonosOperativo;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class M06BonosAccesoM11
{
    public function __construct(
        private readonly AutorizacionCapacidadM11 $autorizacion,
    ) {}

    public function operativo(): void
    {
        if (! M06BonosOperativo::disponible()) {
            throw new HttpException(503, 'Bonos masivos no habilitados.');
        }
    }

    public function puedeConsultar(User $user): void
    {
        $this->operativo();
        if ($this->autorizar($user, 'bonos.liquidacion.consultar')) {
            return;
        }
        throw new HttpException(403);
    }

    public function puedePreparar(User $user): void
    {
        $this->operativo();
        if ($this->autorizar($user, 'bonos.liquidacion.preparar')) {
            return;
        }
        throw new HttpException(403);
    }

    public function puedeImportar(User $user): void
    {
        $this->operativo();
        if ($this->autorizar($user, 'bonos.liquidacion.importar')) {
            return;
        }
        throw new HttpException(403);
    }

    public function puedeCalcular(User $user): void
    {
        $this->operativo();
        if ($this->autorizar($user, 'bonos.liquidacion.calcular')) {
            return;
        }
        throw new HttpException(403);
    }

    public function puedeValidar(User $user): void
    {
        $this->operativo();
        if ($this->autorizar($user, 'bonos.liquidacion.validar')) {
            return;
        }
        throw new HttpException(403);
    }

    public function puedeConfirmar(User $user): void
    {
        $this->operativo();
        if ($this->autorizar($user, 'bonos.liquidacion.confirmar')) {
            return;
        }
        throw new HttpException(403);
    }

    public function puedeDespachar(User $user): void
    {
        $this->operativo();
        if ($this->autorizar($user, 'bonos.liquidacion.despachar')) {
            return;
        }
        throw new HttpException(403);
    }

    public function puedeConsultarAvance(User $user): void
    {
        $this->puedeConsultar($user);
    }

    public function puedeExportar(User $user): void
    {
        $this->operativo();
        if ($this->autorizar($user, 'bonos.liquidacion.exportar')) {
            return;
        }
        throw new HttpException(403);
    }

    private function autorizar(User $user, string $codigo): bool
    {
        return $this->autorizacion->autorizar($user, $codigo, AlcanceM11::Comite)
            || $this->autorizacion->autorizar($user, $codigo, AlcanceM11::Global);
    }
}