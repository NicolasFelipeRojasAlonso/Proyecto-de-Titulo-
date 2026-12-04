<?php

namespace App\Services\M15;

use App\Enums\EstadoReporteSocio;
use App\Models\BeneficioSolicitud;
use App\Models\M09OrdenPago;
use App\Models\MovimientoFinanciero;
use App\Models\ReporteSocioSolicitud;
use App\Models\Socio;
use App\Models\SolicitudIncorporacion;
use App\Models\User;

final class M15DestinoAutorizadoResolver
{
    /**
     * @return array{ruta: string, ref: string, path: string|null, disponible: bool}
     */
    public function resolver(User $user, string $destinoRuta, string $destinoRef): array
    {
        if ($destinoRuta === 'socio.incorporacion.estado') {
            return $this->incorporacionEstado($user, $destinoRef);
        }

        $socio = Socio::query()->where('user_id', $user->id)->first();
        if ($socio === null) {
            return ['ruta' => $destinoRuta, 'ref' => $destinoRef, 'path' => null, 'disponible' => false];
        }

        return match ($destinoRuta) {
            'socio.beneficios.expediente' => $this->expedienteBeneficio($socio, $destinoRef),
            'socio.cartola.movimiento' => $this->cartolaMovimiento($socio, $destinoRef),
            'socio.reportes.descarga' => $this->reporteCartolaListo($socio, $destinoRef),
            default => ['ruta' => $destinoRuta, 'ref' => $destinoRef, 'path' => null, 'disponible' => false],
        };
    }

    /**
     * @return array{ruta: string, ref: string, path: string|null, disponible: bool}
     */
    private function incorporacionEstado(User $user, string $folio): array
    {
        if ($folio === '') {
            return [
                'ruta' => 'socio.incorporacion.estado',
                'ref' => $folio,
                'path' => null,
                'disponible' => false,
            ];
        }

        $solicitud = SolicitudIncorporacion::query()
            ->where('folio', $folio)
            ->where('user_id', $user->id)
            ->first();

        if ($solicitud === null) {
            return [
                'ruta' => 'socio.incorporacion.estado',
                'ref' => $folio,
                'path' => null,
                'disponible' => false,
            ];
        }

        return [
            'ruta' => 'socio.incorporacion.estado',
            'ref' => $folio,
            'path' => '/socio/incorporacion',
            'disponible' => true,
        ];
    }

    /**
     * @return array{ruta: string, ref: string, path: string|null, disponible: bool}
     */
    private function expedienteBeneficio(Socio $socio, string $ref): array
    {
        $id = (int) $ref;
        $solicitud = BeneficioSolicitud::query()->where('id', $id)->where('socio_id', $socio->id)->first();
        if ($solicitud === null || $solicitud->estado === 'BORRADOR') {
            return [
                'ruta' => 'socio.beneficios.expediente',
                'ref' => $ref,
                'path' => null,
                'disponible' => false,
            ];
        }

        return [
            'ruta' => 'socio.beneficios.expediente',
            'ref' => $ref,
            'path' => '/socio/beneficios',
            'disponible' => true,
        ];
    }

    /**
     * @return array{ruta: string, ref: string, path: string|null, disponible: bool}
     */
    private function cartolaMovimiento(Socio $socio, string $ref): array
    {
        if ($ref === '') {
            return [
                'ruta' => 'socio.cartola.movimiento',
                'ref' => $ref,
                'path' => null,
                'disponible' => false,
            ];
        }

        $orden = M09OrdenPago::query()
            ->where('socio_id', $socio->id)
            ->where('cartola_movimiento_id', $ref)
            ->first();
        if ($orden === null) {
            return [
                'ruta' => 'socio.cartola.movimiento',
                'ref' => $ref,
                'path' => null,
                'disponible' => false,
            ];
        }

        if ($orden->movimiento_financiero_id !== null) {
            $mov = MovimientoFinanciero::query()->find($orden->movimiento_financiero_id);
            if ($mov === null || $mov->estado !== 'ACREDITADO') {
                return [
                    'ruta' => 'socio.cartola.movimiento',
                    'ref' => $ref,
                    'path' => null,
                    'disponible' => false,
                ];
            }
        }

        return [
            'ruta' => 'socio.cartola.movimiento',
            'ref' => $ref,
            'path' => '/socio/cartola',
            'disponible' => true,
        ];
    }

    /**
     * @return array{ruta: string, ref: string, path: string|null, disponible: bool}
     */
    private function reporteCartolaListo(Socio $socio, string $publicId): array
    {
        if ($publicId === '') {
            return [
                'ruta' => 'socio.reportes.descarga',
                'ref' => $publicId,
                'path' => null,
                'disponible' => false,
            ];
        }

        $reporte = ReporteSocioSolicitud::query()
            ->where('public_id', $publicId)
            ->where('socio_id', $socio->id)
            ->first();

        if ($reporte === null || $reporte->estado !== EstadoReporteSocio::Listo) {
            return [
                'ruta' => 'socio.reportes.descarga',
                'ref' => $publicId,
                'path' => null,
                'disponible' => false,
            ];
        }

        return [
            'ruta' => 'socio.reportes.descarga',
            'ref' => $publicId,
            'path' => '/socio/cartola',
            'disponible' => true,
        ];
    }
}