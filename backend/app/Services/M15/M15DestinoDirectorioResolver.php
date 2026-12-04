<?php

namespace App\Services\M15;

use App\Enums\AlcanceM11;
use App\Models\BeneficioSolicitud;
use App\Models\Solicitud;
use App\Models\SolicitudIncorporacion;
use App\Models\User;
use App\Services\M11\AutorizacionCapacidadM11;

final class M15DestinoDirectorioResolver
{
    public function __construct(
        private readonly AutorizacionCapacidadM11 $autorizacion,
    ) {}

    /**
     * @return array{ruta: string, ref: string, path: string|null, disponible: bool}
     */
    public function resolver(User $user, string $destinoRuta, string $destinoRef): array
    {
        if (! $user->esDirectorio()) {
            return ['ruta' => $destinoRuta, 'ref' => $destinoRef, 'path' => null, 'disponible' => false];
        }

        return match ($destinoRuta) {
            'directorio.reembolsos.detalle' => $this->salud($user, $destinoRef),
            'directorio.beneficios.detalle' => $this->beneficio($user, $destinoRef),
            'directorio.incorporaciones.detalle' => $this->incorporacion($user, $destinoRef),
            'directorio.aportes.periodo' => $this->aportesPeriodo($user, $destinoRef),
            default => ['ruta' => $destinoRuta, 'ref' => $destinoRef, 'path' => null, 'disponible' => false],
        };
    }

    /**
     * @return array{ruta: string, ref: string, path: string|null, disponible: bool}
     */
    private function salud(User $user, string $ref): array
    {
        $id = (int) $ref;
        if (! Solicitud::query()->whereKey($id)->exists()) {
            return $this->noDisponible('directorio.reembolsos.detalle', $ref);
        }
        $ok = $this->autorizacion->autorizar($user, 'reembolsos.solicitud.revisar', AlcanceM11::Comite)
            || $this->autorizacion->autorizar($user, 'reembolsos.solicitud.revisar', AlcanceM11::Global);

        return [
            'ruta' => 'directorio.reembolsos.detalle',
            'ref' => $ref,
            'path' => $ok ? '/directorio/solicitudes/'.$ref : null,
            'disponible' => $ok,
        ];
    }

    /**
     * @return array{ruta: string, ref: string, path: string|null, disponible: bool}
     */
    private function beneficio(User $user, string $ref): array
    {
        $id = (int) $ref;
        if (! BeneficioSolicitud::query()->whereKey($id)->exists()) {
            return $this->noDisponible('directorio.beneficios.detalle', $ref);
        }
        $ok = $this->autorizacion->autorizar($user, 'beneficios.solicitud.revisar', AlcanceM11::Comite)
            || $this->autorizacion->autorizar($user, 'beneficios.solicitud.revisar', AlcanceM11::Global);

        return [
            'ruta' => 'directorio.beneficios.detalle',
            'ref' => $ref,
            'path' => $ok ? '/directorio/beneficios/'.$ref : null,
            'disponible' => $ok,
        ];
    }

    /**
     * @return array{ruta: string, ref: string, path: string|null, disponible: bool}
     */
    private function incorporacion(User $user, string $ref): array
    {
        $id = (int) $ref;
        if (! SolicitudIncorporacion::query()->whereKey($id)->exists()) {
            return $this->noDisponible('directorio.incorporaciones.detalle', $ref);
        }
        $ok = $this->autorizacion->autorizar($user, 'incorporaciones.solicitud.revisar', AlcanceM11::Comite)
            || $this->autorizacion->autorizar($user, 'incorporaciones.solicitud.revisar', AlcanceM11::Global);

        return [
            'ruta' => 'directorio.incorporaciones.detalle',
            'ref' => $ref,
            'path' => $ok ? '/directorio/incorporaciones/'.$ref : null,
            'disponible' => $ok,
        ];
    }

    /**
     * @return array{ruta: string, ref: string, path: string|null, disponible: bool}
     */
    private function aportesPeriodo(User $user, string $periodoYm): array
    {
        if ($periodoYm === '' || ! preg_match('/^\d{4}-\d{2}$/', $periodoYm)) {
            return $this->noDisponible('directorio.aportes.periodo', $periodoYm);
        }
        $ok = $this->autorizacion->autorizar($user, 'aportes.conciliacion.confirmar', AlcanceM11::Comite)
            || $this->autorizacion->autorizar($user, 'aportes.conciliacion.confirmar', AlcanceM11::Global);
        if (! $ok) {
            return $this->noDisponible('directorio.aportes.periodo', $periodoYm);
        }

        return [
            'ruta' => 'directorio.aportes.periodo',
            'ref' => $periodoYm,
            'path' => '/directorio/aportes/periodos/'.$periodoYm,
            'disponible' => true,
        ];
    }

    /**
     * @return array{ruta: string, ref: string, path: string|null, disponible: bool}
     */
    private function noDisponible(string $ruta, string $ref): array
    {
        return ['ruta' => $ruta, 'ref' => $ref, 'path' => null, 'disponible' => false];
    }
}