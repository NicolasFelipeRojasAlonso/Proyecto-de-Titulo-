<?php

namespace App\Policies;

use App\Models\AbonoAporte;
use App\Models\User;
use App\Support\AportesOperativo;

/**
 * Reverso: permiso granular M11 (aportes.abono.revertir) pendiente de FV-05.
 * Mientras tanto, directorio en entornos con M07 habilitado (local/testing).
 */
class AbonoAportePolicy
{
    public function revertir(User $user, AbonoAporte $abono): bool
    {
        if (! AportesOperativo::disponible()) {
            return false;
        }

        return $user->esDirectorio();
    }
}