<?php

namespace App\Services\M09;

use App\Enums\AlcanceM11;
use App\Models\User;
use App\Services\M11\AutorizacionCapacidadM11;
use App\Support\M09FinanzasOperativo;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class M09FinanzasAccesoM11
{
    public function __construct(
        private readonly AutorizacionCapacidadM11 $autorizacion,
    ) {}

    public function operativo(): void
    {
        if (! M09FinanzasOperativo::disponible()) {
            throw new HttpException(503, 'Órdenes de pago no habilitadas.');
        }
    }

    public function puedeConsultar(User $user): void
    {
        $this->operativo();
        if ($this->autorizar($user, 'finanzas.pago.consultar')) {
            return;
        }
        throw new HttpException(403);
    }

    public function puedeVisar(User $user): void
    {
        $this->operativo();
        if ($this->autorizar($user, 'finanzas.pago.visar')) {
            return;
        }
        throw new HttpException(403);
    }

    public function puedeRegistrar(User $user): void
    {
        $this->operativo();
        if ($this->autorizar($user, 'finanzas.pago.registrar')) {
            return;
        }
        throw new HttpException(403);
    }

    public function puedeRevertirMovimiento(User $user): void
    {
        $this->operativo();
        if ($this->tieneRevertirMovimiento($user)) {
            return;
        }
        throw new HttpException(403);
    }

    public function tieneRevertirMovimiento(User $user): bool
    {
        return $this->autorizar($user, 'finanzas.movimiento.revertir');
    }

    private function autorizar(User $user, string $codigo): bool
    {
        return $this->autorizacion->autorizar($user, $codigo, AlcanceM11::Comite)
            || $this->autorizacion->autorizar($user, $codigo, AlcanceM11::Global);
    }
}