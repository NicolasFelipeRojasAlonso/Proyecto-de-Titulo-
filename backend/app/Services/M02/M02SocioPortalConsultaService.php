<?php

namespace App\Services\M02;

use App\Enums\EstadoIncorporacion;
use App\Models\Socio;
use App\Models\SolicitudIncorporacion;
use App\Models\User;
use App\Services\Reembolso\ReglasReembolso;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class M02SocioPortalConsultaService
{
    /**
     * @return array<string, mixed>
     */
    public function fichaPropia(User $user): array
    {
        /** @var Socio|null $socio */
        $socio = Socio::query()->where('user_id', $user->id)->with('cargasFamiliares')->first();
        if ($socio === null) {
            throw new NotFoundHttpException;
        }

        $habilitacion = $socio->fecha_habilitacion_beneficios
            ?? ReglasReembolso::fechaHabilitacionBeneficios($socio->fecha_ingreso);

        return [
            'socio_id' => (int) $socio->id,
            'nombre' => $user->name,
            'run' => $socio->run,
            'grado' => $socio->grado,
            'calidad_contractual' => $socio->calidad_contractual,
            'fecha_ingreso' => $socio->fecha_ingreso->toDateString(),
            'fecha_habilitacion_beneficios' => $habilitacion->toDateString(),
            'cargas_count' => $socio->cargasFamiliares->count(),
            'carencia_cumplida' => ReglasReembolso::cumpleCarencia(
                $socio->fecha_ingreso,
                null,
                $habilitacion,
            ),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function comprobanteIncorporacion(User $user, string $folio): array
    {
        $solicitud = SolicitudIncorporacion::query()
            ->where('folio', $folio)
            ->with(['cargas'])
            ->first();

        if ($solicitud === null || (int) $solicitud->user_id !== (int) $user->id) {
            throw new NotFoundHttpException;
        }

        if ($solicitud->estado === EstadoIncorporacion::Aprobada) {
            return [
                'folio' => $solicitud->folio,
                'estado' => $solicitud->estado->value,
                'fecha_resolucion' => $solicitud->resuelto_at?->toDateString(),
                'run' => $solicitud->run,
                'nombre' => $solicitud->nombre,
                'grado' => $solicitud->grado,
                'calidad_contractual' => $solicitud->calidad_contractual,
                'cargas_declaradas' => $solicitud->cargas->count(),
                'tipo' => 'M02_COMPROBANTE_INCORPORACION_SYNTH',
            ];
        }

        if ($solicitud->estado === EstadoIncorporacion::Rechazada) {
            return [
                'folio' => $solicitud->folio,
                'estado' => $solicitud->estado->value,
                'fecha_resolucion' => $solicitud->resuelto_at?->toDateString(),
                'causal' => $solicitud->observacion_resolucion,
                'run' => $solicitud->run,
                'nombre' => $solicitud->nombre,
                'tipo' => 'M02_RESOLUCION_INCORPORACION_RECHAZO_SYNTH',
            ];
        }

        throw new NotFoundHttpException;
    }
}