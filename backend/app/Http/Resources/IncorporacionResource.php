<?php

namespace App\Http\Resources;

use App\Services\Incorporacion\ReglasIncorporacion;
use App\Services\Reembolso\ReglasReembolso;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\SolicitudIncorporacion */
class IncorporacionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $socio = $this->user?->socio;

        return [
            'id' => $this->folio,
            'id_interno' => $this->id,
            'nombre' => $this->nombre,
            'run' => $this->run,
            'grado' => $this->grado,
            'calidad_contractual' => $this->calidad_contractual,
            'acepta_descuento_4' => $this->acepta_descuento_4,
            'estado' => $this->estado->value,
            'fecha' => $this->created_at?->format('Y-m-d'),
            'fecha_solicitud' => $this->created_at?->format('Y-m-d'),
            'fecha_resolucion_sesion' => $this->resuelto_at?->format('Y-m-d'),
            'observacion_resolucion' => $this->observacion_resolucion,
            'cargas' => $this->cargas->map(fn ($c) => [
                'nombre' => $c->nombre,
                'run' => $c->run,
            ]),
            'timeline' => $this->historial->map(fn ($h) => [
                'titulo' => ucfirst($h->accion),
                'fecha' => $h->created_at->format('Y-m-d'),
                'detalle' => $h->detalle,
            ]),
            'advertencia_periodo' => ReglasIncorporacion::advertenciaPeriodo(),
            'socio' => $socio ? [
                'fecha_ingreso' => $socio->fecha_ingreso->format('Y-m-d'),
                'fecha_habilitacion_beneficios' => $socio->fecha_habilitacion_beneficios?->format('Y-m-d'),
                'carencia_cumplida' => ReglasReembolso::cumpleCarencia($socio->fecha_ingreso),
            ] : null,
        ];
    }
}