<?php

namespace App\Services\Aportes;

use App\Enums\AlcanceM11;
use App\Models\User;
use App\Services\M11\AutorizacionCapacidadM11;
use App\Support\AportesOperativo;

final class AportesAccesoM11
{
    public function __construct(
        private readonly AutorizacionCapacidadM11 $autorizacion,
    ) {}

    public static function pilotoActivo(): bool
    {
        if (! AportesOperativo::disponible()) {
            return false;
        }

        return (bool) config('bienestar.aportes.piloto_permisos_m11');
    }

    public function puedeConsultarPeriodos(User $user): bool
    {
        if (! AportesOperativo::disponible()) {
            return false;
        }
        if (! self::pilotoActivo()) {
            return $user->esDirectorio();
        }

        return $this->tiene($user, 'aportes.periodo.consultar');
    }

    public function puedeConsultarHistorial(User $user): bool
    {
        if (! AportesOperativo::disponible()) {
            return false;
        }
        if (! self::pilotoActivo()) {
            return $user->esDirectorio();
        }

        return $this->tiene($user, 'aportes.historial.consultar');
    }

    public function puedeDescargarDocumento(User $user): bool
    {
        if (! AportesOperativo::disponible()) {
            return false;
        }
        if (! self::pilotoActivo()) {
            return $user->esDirectorio();
        }

        return $this->tiene($user, 'aportes.documento.descargar');
    }

    private function tiene(User $user, string $codigo): bool
    {
        return $this->autorizacion->autorizar($user, $codigo, AlcanceM11::Comite)
            || $this->autorizacion->autorizar($user, $codigo, AlcanceM11::Global);
    }
}