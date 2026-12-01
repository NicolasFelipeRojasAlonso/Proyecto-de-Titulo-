<?php

namespace App\Policies;

use App\Models\RegularizacionAporte;
use App\Models\User;
use App\Support\AportesOperativo;

/**
 * Reverso: permiso granular M11 (aportes.regularizacion.revertir) pendiente de FV-05.
 */
class RegularizacionAportePolicy
{
    public function revertir(User $user, RegularizacionAporte $regularizacion): bool
    {
        if (! AportesOperativo::disponible()) {
            return false;
        }

        return $user->esDirectorio();
    }
}