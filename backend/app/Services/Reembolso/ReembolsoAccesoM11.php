<?php

namespace App\Services\Reembolso;

use App\Enums\AlcanceM11;
use App\Models\User;
use App\Services\M11\AutorizacionCapacidadM11;

final class ReembolsoAccesoM11
{
    public function __construct(
        private readonly AutorizacionCapacidadM11 $autorizacion,
    ) {}

    public function puedeConsultarSolicitudes(User $user): bool
    {
        return $this->autorizacion->autorizar($user, 'reembolsos.solicitud.consultar', AlcanceM11::Comite)
            || $this->autorizacion->autorizar($user, 'reembolsos.solicitud.consultar', AlcanceM11::Global);
    }
}