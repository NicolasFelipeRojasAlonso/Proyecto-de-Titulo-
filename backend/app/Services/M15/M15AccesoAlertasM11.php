<?php

namespace App\Services\M15;

use App\Enums\AlcanceM11;
use App\Models\User;
use App\Services\M11\AutorizacionCapacidadM11;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class M15AccesoAlertasM11
{
    public function __construct(
        private readonly AutorizacionCapacidadM11 $autorizacion,
    ) {}

    public function puedeConsultarBandeja(User $user): void
    {
        if ($this->autorizacion->autorizar($user, 'notificaciones.alerta.consultar', AlcanceM11::Global)) {
            return;
        }
        if ($this->autorizacion->autorizar($user, 'notificaciones.alerta.consultar', AlcanceM11::Comite)) {
            return;
        }
        throw new HttpException(403);
    }
}