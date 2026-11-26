<?php

namespace App\Policies;

use App\Models\SolicitudIncorporacion;
use App\Models\User;

class IncorporacionPolicy
{
    public function view(User $user, SolicitudIncorporacion $solicitud): bool
    {
        if ($user->esDirectorio()) {
            return true;
        }

        return $user->id === $solicitud->user_id;
    }

    public function resolver(User $user, SolicitudIncorporacion $solicitud): bool
    {
        unset($solicitud);

        return $user->esDirectorio();
    }
}