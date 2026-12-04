<?php

namespace App\Policies;

use App\Models\MovimientoFinanciero;
use App\Models\User;
use App\Services\M09\M09FinanzasAccesoM11;
use App\Support\M09FinanzasOperativo;

/**
 * Rectificación: permiso M11 `finanzas.movimiento.revertir` (sintético local/testing: directorio operativo).
 */
class MovimientoFinancieroPolicy
{
    public function view(User $user, MovimientoFinanciero $movimiento): bool
    {
        if (! M09FinanzasOperativo::disponible()) {
            return false;
        }

        if ($user->esDirectorio() && app()->environment(['local', 'testing'])) {
            return true;
        }

        return app(M09FinanzasAccesoM11::class)->tieneRevertirMovimiento($user)
            || $this->puedeConsultarFinanzas($user);
    }

    public function rectificar(User $user, MovimientoFinanciero $movimiento): bool
    {
        if (! M09FinanzasOperativo::disponible()) {
            return false;
        }

        if ($user->esDirectorio() && app()->environment(['local', 'testing'])) {
            return true;
        }

        return app(M09FinanzasAccesoM11::class)->tieneRevertirMovimiento($user);
    }

    private function puedeConsultarFinanzas(User $user): bool
    {
        try {
            app(M09FinanzasAccesoM11::class)->puedeConsultar($user);

            return true;
        } catch (\Throwable) {
            return false;
        }
    }
}