<?php

namespace App\Services\M05;

use App\Enums\AlcanceM11;
use App\Models\Socio;
use App\Models\User;
use App\Services\M11\AutorizacionCapacidadM11;
use App\Support\M05BeneficiosOperativo;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class M05BeneficiosAccesoM11
{
    public function __construct(
        private readonly AutorizacionCapacidadM11 $autorizacion,
    ) {}

    public function operativo(): void
    {
        if (! M05BeneficiosOperativo::disponible()) {
            throw new HttpException(503, 'Beneficios no habilitados en este entorno.');
        }
    }

    public function socioDesdeSesion(User $user): Socio
    {
        $socio = $user->socio;
        if ($socio === null) {
            throw new HttpException(403);
        }

        return $socio;
    }

    public function revalidarPropio(User $user, Socio $socio): void
    {
        if ((int) $user->socio?->id !== (int) $socio->id) {
            throw new HttpException(403);
        }
    }

    public function puedeCatalogo(User $user): void
    {
        $this->operativo();
        if ($this->autorizacion->autorizar($user, 'beneficios.catalogo.consultar', AlcanceM11::Asignado, [
            'socio_user_id' => $user->id,
        ])) {
            return;
        }
        if ($user->socio && app()->environment(['local', 'testing'])) {
            return;
        }
        throw new HttpException(403);
    }

    public function puedeCrear(User $user, Socio $socio): void
    {
        $this->operativo();
        if ($this->autorizacion->autorizar($user, 'beneficios.solicitud.crear', AlcanceM11::Asignado, [
            'socio_user_id' => $socio->user_id,
        ])) {
            return;
        }
        if (app()->environment(['local', 'testing']) && (int) $user->socio?->id === (int) $socio->id) {
            return;
        }
        throw new HttpException(403);
    }

    public function puedeConsultarPropia(User $user, Socio $socio): void
    {
        $this->operativo();
        if ($this->autorizacion->autorizar($user, 'beneficios.solicitud.consultar_propia', AlcanceM11::Asignado, [
            'socio_user_id' => $socio->user_id,
        ])) {
            return;
        }
        if (app()->environment(['local', 'testing']) && (int) $user->socio?->id === (int) $socio->id) {
            return;
        }
        throw new HttpException(403);
    }

    public function puedeRevisarDirectorio(User $user): void
    {
        $this->operativo();
        if ($this->autorizacion->autorizar($user, 'beneficios.solicitud.revisar', AlcanceM11::Comite)) {
            return;
        }
        if ($this->autorizacion->autorizar($user, 'beneficios.solicitud.revisar', AlcanceM11::Global)) {
            return;
        }
        throw new HttpException(403);
    }

    public function puedeResolverDirectorio(User $user): void
    {
        $this->operativo();
        if ($this->autorizacion->autorizar($user, 'beneficios.solicitud.resolver', AlcanceM11::Comite)) {
            return;
        }
        if ($this->autorizacion->autorizar($user, 'beneficios.solicitud.resolver', AlcanceM11::Global)) {
            return;
        }
        throw new HttpException(403);
    }

    public function puedeVotarDirectorio(User $user): void
    {
        $this->operativo();
        if ($this->autorizacion->autorizar($user, 'beneficios.solicitud.votar', AlcanceM11::Comite)) {
            return;
        }
        if ($this->autorizacion->autorizar($user, 'beneficios.solicitud.votar', AlcanceM11::Global)) {
            return;
        }
        throw new HttpException(403);
    }

    public function puedeDescargarDocumento(User $user): void
    {
        $this->operativo();
        if ($this->autorizacion->autorizar($user, 'beneficios.documento.descargar', AlcanceM11::Comite)) {
            return;
        }
        if ($this->autorizacion->autorizar($user, 'beneficios.documento.descargar', AlcanceM11::Global)) {
            return;
        }
        if ($this->autorizacion->autorizar($user, 'beneficios.solicitud.revisar', AlcanceM11::Comite)) {
            return;
        }
        throw new HttpException(403);
    }

    public function puedeDescargarDocumentoClinico(User $user): void
    {
        $this->operativo();
        if ($this->autorizacion->autorizar($user, 'beneficios.documento.descargar', AlcanceM11::Comite)) {
            return;
        }
        if ($this->autorizacion->autorizar($user, 'beneficios.documento.descargar', AlcanceM11::Global)) {
            return;
        }
        throw new HttpException(403);
    }

    public function puedeRegistrarAdministrativo(User $user): void
    {
        $this->puedeResolverDirectorio($user);
    }
}