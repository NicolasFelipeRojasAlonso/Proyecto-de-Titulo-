<?php

namespace App\Http\Resources;

use App\Enums\EstadoIncorporacion;
use App\Models\SolicitudIncorporacion;
use App\Services\Reembolso\ReglasReembolso;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Socio */
class SocioDirectorioResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $user = $this->user;
        $carenciaCumplida = ReglasReembolso::cumpleCarencia(
            $this->fecha_ingreso,
            null,
            $this->fecha_habilitacion_beneficios,
        );

        $incorporacion = SolicitudIncorporacion::query()
            ->where('user_id', $this->user_id)
            ->where('estado', EstadoIncorporacion::Aprobada)
            ->latest()
            ->first();

        return [
            'id' => $this->id,
            'nombre' => $user?->name ?? '—',
            'email' => $user?->email,
            'run' => $this->run,
            'estado' => 'activo',
            'grado' => $this->grado,
            'calidad_contractual' => $this->calidad_contractual,
            'fecha_ingreso' => $this->fecha_ingreso->format('Y-m-d'),
            'fecha_habilitacion_beneficios' => $this->fecha_habilitacion_beneficios?->format('Y-m-d'),
            'unidad' => $this->unidad,
            'prevision' => $this->prevision,
            'cargas_count' => $this->cargas_count ?? $this->cargasFamiliares()->count(),
            'carencia_estado' => $carenciaCumplida ? 'cumplida' : 'vigente',
            'carencia_cumplida' => $carenciaCumplida,
            'incorporacion_folio' => $incorporacion?->folio,
            'cargas' => $this->whenLoaded('cargasFamiliares', fn () => $this->cargasFamiliares->map(fn ($c) => [
                'id' => (int) $c->id,
                'nombre' => $c->nombre,
                'run' => $c->run,
                'estado' => $c->estado,
                'revision_identidad' => (int) ($c->revision_identidad ?? 1),
            ])),
        ];
    }
}