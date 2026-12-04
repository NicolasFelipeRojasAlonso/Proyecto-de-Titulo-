<?php

namespace App\Services\Reembolso;

use App\Models\Solicitud;
use App\Models\SolicitudHistorial;
use Carbon\CarbonInterface;

final class Pv10SubsanacionSinteticaPolicy
{
    /**
     * @return array{
     *     habilitada: bool,
     *     productiva_pendiente: bool,
     *     dias_ventana: int,
     *     evidencia_declaracion_id: int,
     *     campos_editables: list<string>,
     * }
     */
    public function config(): array
    {
        $m04 = config('bienestar.m04', []);

        return [
            'habilitada' => (bool) ($m04['pv10_subsanacion_sintetica'] ?? false),
            'productiva_pendiente' => (bool) ($m04['pv10_subsanacion_productiva_pendiente'] ?? true),
            'dias_ventana' => max(1, (int) ($m04['pv10_dias_ventana_subsanacion'] ?? 60)),
            'evidencia_declaracion_id' => (int) ($m04['pv10_evidencia_declaracion_id'] ?? 1040),
            'campos_editables' => array_values($m04['pv10_campos_editables'] ?? ['monto_solicitado', 'documentos']),
        ];
    }

    public function asegurarHabilitada(): void
    {
        if (! $this->config()['habilitada']) {
            throw new \DomainException('La subsanación post-observación no está habilitada en este entorno.');
        }
    }

    public function dentroDeVentana(Solicitud $solicitud, ?CarbonInterface $ahora = null): bool
    {
        $inicio = $this->inicioObservacion($solicitud);
        if ($inicio === null) {
            return false;
        }
        $ahora = $ahora ?? now();
        $limite = $inicio->copy()->addDays($this->config()['dias_ventana']);

        return $ahora->lessThanOrEqualTo($limite);
    }

    public function inicioObservacion(Solicitud $solicitud): ?CarbonInterface
    {
        /** @var SolicitudHistorial|null $fila */
        $fila = SolicitudHistorial::query()
            ->where('solicitud_id', $solicitud->id)
            ->where('accion', 'observada')
            ->orderByDesc('created_at')
            ->first();

        return $fila?->created_at;
    }
}