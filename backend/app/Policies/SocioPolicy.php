<?php

namespace App\Policies;

use App\Models\Socio;
use App\Models\User;

class SocioPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->esDirectorio();
    }

    public function view(User $user, Socio $socio): bool
    {
        unset($socio);

        return $user->esDirectorio();
    }

    public function reingresar(User $user, Socio $socio): bool
    {
        unset($socio);

        return $user->esDirectorio();
    }

    public function entregarRrhh(User $user, Socio $socio): bool
    {
        unset($socio);

        return $user->esDirectorio();
    }
}