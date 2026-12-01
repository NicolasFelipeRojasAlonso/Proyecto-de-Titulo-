<?php

namespace App\Services\Aportes;

use App\Models\AbonoAporte;
use App\Models\BaseAportePeriodo;
use App\Models\BaseAporteSocio;
use App\Models\ConciliacionAporte;
use App\Models\PeriodoAporte;
use Illuminate\Support\Facades\DB;

final class ConsultaPeriodoAporteService
{
    /**
     * @return array<string, mixed>
     */
    public function payload(PeriodoAporte $periodo): array
    {
        $conciliacion = ConciliacionAporte::query()
            ->where('periodo_aporte_id', $periodo->id)
            ->where('version', $periodo->version_vigente)
            ->first();

        $baseResumen = null;
        if ($conciliacion?->base_periodo_id) {
            $base = BaseAportePeriodo::query()
                ->with(['socios.socio'])
                ->find($conciliacion->base_periodo_id);
            if ($base) {
                $baseResumen = [
                    'base_version' => $base->version,
                    'estado' => $base->estado->value,
                    'fuente_ref' => $base->fuente_ref,
                    'documento_id' => $base->documento_id,
                    'registrado_at' => $base->created_at?->toIso8601String(),
                    'socios' => $base->socios->map(fn (BaseAporteSocio $fila) => [
                        'socio_id' => $fila->socio_id,
                        'run' => $fila->socio?->run,
                        'condicion' => $fila->condicion->value,
                        'esperado_clp' => $fila->esperado_clp,
                    ])->values()->all(),
                ];
            }
        }

        $abonos = [];
        if ($conciliacion) {
            $ids = DB::table('conciliacion_abonos')
                ->where('conciliacion_aporte_id', $conciliacion->id)
                ->pluck('abono_aporte_id');

            if ($ids->isNotEmpty()) {
                $abonos = AbonoAporte::query()
                    ->with('movimiento')
                    ->whereIn('id', $ids)
                    ->orderBy('id')
                    ->get()
                    ->map(fn (AbonoAporte $abono) => [
                        'id' => $abono->id,
                        'movimiento_financiero_id' => $abono->movimiento_financiero_id,
                        'monto_clp' => $abono->monto_clp,
                        'fecha_efectiva' => $abono->fecha_efectiva->format('Y-m-d'),
                        'documento_id' => $abono->documento_id,
                        'medio' => $abono->movimiento?->medio,
                        'cuenta_id' => $abono->movimiento?->cuenta_id,
                        'referencia' => $abono->movimiento?->referencia,
                    ])
                    ->values()
                    ->all();
            }
        }

        return [
            'periodo' => $periodo->periodo->format('Y-m'),
            'periodo_version_vigente' => $periodo->version_vigente,
            'importacion_vigente_id' => $conciliacion?->importacion_descuento_id,
            'conciliacion_estado' => $conciliacion?->estado->value,
            'total_nomina_clp' => $conciliacion?->total_nomina_clp,
            'total_abono_clp' => $conciliacion?->total_abono_clp,
            'base_vigente' => $baseResumen,
            'abonos' => $abonos,
        ];
    }
}