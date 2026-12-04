<?php

namespace App\Policies;

use App\Models\Socio;
use App\Models\User;
use App\Services\M02\M02AccesoM11;

class SocioPolicy
{
    public function viewAny(User $user): bool
    {
        return app(M02AccesoM11::class)->puedeConsultarFicha($user);
    }

    public function view(User $user, Socio $socio): bool
    {
        unset($socio);

        return app(M02AccesoM11::class)->puedeConsultarFicha($user);
    }

    public function reingresar(User $user, Socio $socio): bool
    {
        unset($socio);

        return $user->esDirectorio();
    }

    public function entregarRrhh(User $user, Socio $socio): bool
    {
        unset($socio);

        return app(M02AccesoM11::class)->puedeEnviarEntregaRrhh($user);
    }
}