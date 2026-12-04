<?php

namespace App\Policies;

use App\Models\SolicitudIncorporacion;
use App\Models\User;

class IncorporacionPolicy
{
    public function view(User $user, SolicitudIncorporacion $solicitud): bool
    {
        if ((int) $user->id === (int) $solicitud->user_id) {
            return true;
        }

        return app(\App\Services\M02\M02AccesoM11::class)->puedeRevisarExpediente($user);
    }

    public function resolver(User $user, SolicitudIncorporacion $solicitud): bool
    {
        unset($solicitud);

        return $user->esDirectorio();
    }
}