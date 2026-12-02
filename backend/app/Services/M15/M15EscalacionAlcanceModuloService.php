<?php

namespace App\Services\M15;

use App\Enums\AlcanceM11;
use App\Models\User;
use App\Services\M11\AutorizacionCapacidadM11;

final class M15EscalacionAlcanceModuloService
{
    public function __construct(
        private readonly AutorizacionCapacidadM11 $autorizacion,
    ) {}

    public function puedeRevisarExpediente(User $user, string $tipoExpediente): bool
    {
        $permiso = match (strtoupper($tipoExpediente)) {
            'SALUD' => 'reembolsos.solicitud.revisar',
            'BENEFICIO' => 'beneficios.solicitud.revisar',
            'INCORPORACION' => 'incorporaciones.solicitud.revisar',
            default => null,
        };
        if ($permiso === null) {
            return false;
        }

        return $this->autorizacion->autorizar($user, $permiso, AlcanceM11::Comite)
            || $this->autorizacion->autorizar($user, $permiso, AlcanceM11::Global);
    }

    public function puedeConsultarAvisos(User $user): bool
    {
        return $this->autorizacion->autorizar($user, 'notificaciones.aviso.consultar', AlcanceM11::Comite)
            || $this->autorizacion->autorizar($user, 'notificaciones.aviso.consultar', AlcanceM11::Global);
    }
}