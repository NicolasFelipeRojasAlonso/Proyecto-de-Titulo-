<?php

namespace App\Policies;

use App\Models\ImportacionDescuento;
use App\Models\User;
use App\Support\AportesOperativo;

class ImportacionDescuentoPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->puedeOperar($user);
    }

    public function view(User $user, ImportacionDescuento $importacion): bool
    {
        if (! $this->puedeOperar($user)) {
            return false;
        }

        if (! AportesOperativo::perfilPermitido($importacion->perfil_codigo)) {
            return false;
        }

        return $this->esTitularDelLote($user, $importacion);
    }

    public function crear(User $user): bool
    {
        return $this->puedeOperar($user);
    }

    public function validar(User $user, ImportacionDescuento $importacion): bool
    {
        if (! $this->puedeOperar($user)) {
            return false;
        }

        if (! AportesOperativo::perfilPermitido($importacion->perfil_codigo)) {
            return false;
        }

        return $this->esTitularDelLote($user, $importacion);
    }

    public function confirmar(User $user, ImportacionDescuento $importacion): bool
    {
        return $this->validar($user, $importacion);
    }

    public function descartar(User $user, ImportacionDescuento $importacion): bool
    {
        return $this->validar($user, $importacion);
    }

    /**
     * PENDIENTE_M11: en producción requerirá aportes.importacion.sustituir.
     */
    public function sustituir(User $user, ImportacionDescuento $importacion): bool
    {
        // PENDIENTE_M11: granular aportes.importacion.sustituir fuera de local/testing.
        return $this->validar($user, $importacion);
    }

    private function puedeOperar(User $user): bool
    {
        if (! AportesOperativo::disponible()) {
            return false;
        }

        return $user->esDirectorio();
    }

    private function esTitularDelLote(User $user, ImportacionDescuento $importacion): bool
    {
        return (int) $importacion->cargado_por === (int) $user->id;
    }
}