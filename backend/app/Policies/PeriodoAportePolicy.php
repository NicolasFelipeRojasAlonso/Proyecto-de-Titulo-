<?php

namespace App\Policies;

use App\Models\PeriodoAporte;
use App\Models\User;
use App\Services\Aportes\AportesAccesoM11;
use App\Support\AportesOperativo;

class PeriodoAportePolicy
{
    public function viewAny(User $user): bool
    {
        return $this->puedeConsultar($user);
    }

    public function view(User $user, PeriodoAporte $periodo): bool
    {
        return $this->puedeConsultar($user);
    }

    public function registrarBase(User $user, PeriodoAporte $periodo): bool
    {
        return $this->puedeConsultar($user);
    }

    public function registrarAbono(User $user, PeriodoAporte $periodo): bool
    {
        return $this->puedeConsultar($user);
    }

    public function registrarRegularizacion(User $user, PeriodoAporte $periodo): bool
    {
        return $this->puedeConsultar($user);
    }

    public function previsualizarConciliacion(User $user, PeriodoAporte $periodo): bool
    {
        return $this->puedeConsultar($user);
    }

    public function confirmarConciliacion(User $user, PeriodoAporte $periodo): bool
    {
        return $this->puedeConsultar($user);
    }

    public function historialConciliacion(User $user, PeriodoAporte $periodo): bool
    {
        return app(AportesAccesoM11::class)->puedeConsultarHistorial($user);
    }

    private function puedeConsultar(User $user): bool
    {
        return app(AportesAccesoM11::class)->puedeConsultarPeriodos($user);
    }
}