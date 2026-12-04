<?php

namespace App\Services\M05;

use App\Models\BeneficioSolicitud;
use App\Models\BeneficioSolicitudHistorial;
use Carbon\CarbonInterface;

final class M05Pv10SubsanacionSinteticaPolicy
{
    /**
     * @return array{
     *     habilitada: bool,
     *     productiva_pendiente: bool,
     *     dias_ventana: int,
     *     evidencia_declaracion_id: int,
     * }
     */
    public function config(): array
    {
        $m05 = config('bienestar.m05', []);

        return [
            'habilitada' => (bool) ($m05['pv10_subsanacion_sintetica'] ?? false),
            'productiva_pendiente' => (bool) ($m05['pv10_subsanacion_productiva_pendiente'] ?? true),
            'dias_ventana' => max(1, (int) ($m05['pv10_dias_ventana_subsanacion'] ?? 60)),
            'evidencia_declaracion_id' => (int) ($m05['pv10_evidencia_declaracion_id'] ?? 1041),
        ];
    }

    public function asegurarHabilitada(): void
    {
        if (! $this->config()['habilitada']) {
            throw new \DomainException('La subsanación de beneficios (PV-10) no está habilitada en este entorno.');
        }
    }

    public function dentroDeVentana(BeneficioSolicitud $solicitud, ?CarbonInterface $ahora = null): bool
    {
        $inicio = $this->inicioObservacion($solicitud);
        if ($inicio === null) {
            return false;
        }
        $ahora = $ahora ?? now();
        $limite = $inicio->copy()->addDays($this->config()['dias_ventana']);

        return $ahora->lessThanOrEqualTo($limite);
    }

    public function inicioObservacion(BeneficioSolicitud $solicitud): ?CarbonInterface
    {
        /** @var BeneficioSolicitudHistorial|null $fila */
        $fila = BeneficioSolicitudHistorial::query()
            ->where('solicitud_id', $solicitud->id)
            ->where('accion', 'observada')
            ->orderByDesc('created_at')
            ->first();

        return $fila?->created_at;
    }
}