<?php

namespace App\Services\M11;

use App\Enums\AlcanceM11;
use App\Models\User;
use App\Services\M11\Dto\PermisoEfectivo;

/**
 * Complemento de Policies de dominio: el resolver entrega alcance nominal;
 * aquí se valida el objeto concreto de la operación.
 */
final class EvaluadorAlcanceObjetoM11
{
    /**
     * @param  array{socio_user_id?: int|null, titular_user_id?: int|null, existe?: bool}  $contexto
     */
    public function autorizaObjeto(User $user, PermisoEfectivo $permiso, array $contexto = []): bool
    {
        if (array_key_exists('existe', $contexto) && $contexto['existe'] === false) {
            return false;
        }

        return match ($permiso->alcance) {
            AlcanceM11::Propio => isset($contexto['socio_user_id'])
                && (int) $contexto['socio_user_id'] === (int) $user->id,
            AlcanceM11::Asignado => isset($contexto['titular_user_id'])
                && (int) $contexto['titular_user_id'] === (int) $user->id,
            AlcanceM11::Comite, AlcanceM11::Global => true,
        };
    }
}