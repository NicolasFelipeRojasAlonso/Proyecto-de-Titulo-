<?php

namespace App\Policies;

use App\Models\Solicitud;
use App\Models\User;

class SolicitudPolicy
{
    public function view(User $user, Solicitud $solicitud): bool
    {
        if ($user->esDirectorio()) {
            return true;
        }

        return $user->esSocio() && $user->socio?->id === $solicitud->socio_id;
    }

    public function updateDirectorio(User $user, ?Solicitud $solicitud = null): bool
    {
        return $user->esDirectorio();
    }
}