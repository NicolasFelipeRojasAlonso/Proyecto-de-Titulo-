<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Solicitud */
class SolicitudResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->folio,
            'id_interno' => $this->id,
            'socio' => $this->socio?->user?->name,
            'tipo' => $this->labelTipo(),
            'fecha' => $this->fecha_prestacion->format('Y-m-d'),
            'monto' => $this->monto_solicitado,
            'monto_aprobado' => $this->monto_aprobado,
            'estado' => $this->estado->value,
            'revision_expediente' => (int) ($this->revision_expediente ?? 1),
            'ultima_observacion' => $this->ultima_observacion,
            'prevision' => $this->prevision,
            'beneficiario' => 'Socio',
            'saldo_disponible' => app(\App\Services\Reembolso\CupoSaludService::class)
                ->saldoDisponible($this->socio, (int) $this->fecha_prestacion->year),
            'documentos' => $this->documentos->map(fn ($d) => [
                'nombre' => $d->nombre_original,
                'tipo' => str_contains($d->mime, 'pdf') ? 'pdf' : 'imagen',
                'tipo_requisito' => $d->tipo_requisito,
            ]),
            'timeline' => $this->historial->map(fn ($h) => [
                'titulo' => ucfirst($h->accion),
                'fecha' => $h->created_at->format('Y-m-d'),
                'detalle' => $h->detalle,
            ]),
            'validaciones' => [],
        ];
    }

    private function labelTipo(): string
    {
        return match ($this->tipo_prestacion) {
            'medicamentos' => 'Medicamentos',
            'consulta' => 'Consulta médica',
            'examenes' => 'Exámenes',
            'programa' => 'Programa médico',
            default => 'Otros',
        };
    }
}