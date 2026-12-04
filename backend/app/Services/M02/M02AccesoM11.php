<?php

namespace App\Services\M02;

use App\Enums\AlcanceM11;
use App\Models\User;
use App\Services\M11\AutorizacionCapacidadM11;
use App\Services\M11\ResolverCapacidadesEfectivas;
use Illuminate\Support\Facades\Config;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Controles M02 consultas directorio/portal (SOC-08/SOC-10 · RNF-01). */
final class M02AccesoM11
{
    public function __construct(
        private readonly AutorizacionCapacidadM11 $autorizacion,
        private readonly ResolverCapacidadesEfectivas $resolver,
    ) {}

    public function sinteticoActivo(): bool
    {
        return (bool) Config::get('bienestar.m02.pv_consulta_permisos_sintetico', true);
    }

    private function directorioLegacySinCapacidades(User $actor): bool
    {
        if (! $actor->esDirectorio()) {
            return false;
        }
        $resumen = $this->resolver->resolver($actor);

        return $resumen->permisos === [];
    }

    public function puedeConsultarFicha(User $actor): bool
    {
        if (! $this->sinteticoActivo()) {
            return $actor->esDirectorio();
        }
        if ($this->directorioLegacySinCapacidades($actor)) {
            return true;
        }

        return $this->autorizacion->autorizar($actor, 'socios.ficha.consultar', AlcanceM11::Comite);
    }

    public function assertConsultarFicha(User $actor): void
    {
        if (! $this->puedeConsultarFicha($actor)) {
            throw new NotFoundHttpException;
        }
    }

    public function puedeListarIncorporaciones(User $actor): bool
    {
        if (! $this->sinteticoActivo()) {
            return $actor->esDirectorio();
        }
        if ($this->directorioLegacySinCapacidades($actor)) {
            return true;
        }

        return $this->autorizacion->autorizar($actor, 'incorporaciones.solicitud.consultar', AlcanceM11::Comite);
    }

    public function assertListarIncorporaciones(User $actor): void
    {
        if (! $this->puedeListarIncorporaciones($actor)) {
            throw new NotFoundHttpException;
        }
    }

    public function puedeRevisarExpediente(User $actor): bool
    {
        if (! $this->sinteticoActivo()) {
            return $actor->esDirectorio();
        }
        if ($this->directorioLegacySinCapacidades($actor)) {
            return true;
        }

        return $this->autorizacion->autorizar($actor, 'incorporaciones.solicitud.revisar', AlcanceM11::Comite);
    }

    public function assertRevisarExpediente(User $actor): void
    {
        if (! $this->puedeRevisarExpediente($actor)) {
            throw new NotFoundHttpException;
        }
    }

    public function puedeConsultarEntregaRrhh(User $actor): bool
    {
        if (! $this->sinteticoActivo()) {
            return $actor->esDirectorio();
        }
        if ($this->directorioLegacySinCapacidades($actor)) {
            return true;
        }

        return $this->autorizacion->autorizar($actor, 'socios.entrega_rrhh.consultar', AlcanceM11::Comite);
    }

    public function assertConsultarEntregaRrhh(User $actor): void
    {
        if (! $this->puedeConsultarEntregaRrhh($actor)) {
            throw new NotFoundHttpException;
        }
    }

    public function puedeEnviarEntregaRrhh(User $actor): bool
    {
        if (! $this->sinteticoActivo()) {
            return $actor->esDirectorio();
        }
        if ($this->directorioLegacySinCapacidades($actor)) {
            return true;
        }

        return $this->autorizacion->autorizar($actor, 'socios.entrega_rrhh.enviar', AlcanceM11::Comite)
            || $this->autorizacion->autorizar($actor, 'incorporaciones.solicitud.resolver', AlcanceM11::Comite);
    }

    public function assertEnviarEntregaRrhh(User $actor): void
    {
        if (! $this->puedeEnviarEntregaRrhh($actor)) {
            throw new NotFoundHttpException;
        }
    }
}