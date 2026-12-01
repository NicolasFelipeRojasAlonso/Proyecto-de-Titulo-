<?php

namespace App\Services\Aportes;

use App\Enums\TipoAbonoAporte;
use App\Enums\TipoRegularizacionAporte;
use App\Models\AbonoAporte;
use App\Models\BaseAportePeriodo;
use App\Models\BaseAporteSocio;
use App\Models\ConciliacionAporte;
use App\Models\ConciliacionDetalleSocio;
use App\Models\PeriodoAporte;
use App\Models\RegularizacionAporte;
use App\Models\User;
use App\Support\AportesOperativo;
use App\Support\ComprobanteCargaOperativo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class ConsultaPeriodoAporteService
{
    /**
     * @return array<string, mixed>
     */
    public function payload(PeriodoAporte $periodo, User $consultante): array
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
                $conteos = ['obligados' => 0, 'exentos' => 0, 'pendientes' => 0];
                $sociosPublicos = [];
                foreach ($base->socios as $fila) {
                    $clave = match ($fila->condicion->value) {
                        'OBLIGADO' => 'obligados',
                        'EXENTO' => 'exentos',
                        default => 'pendientes',
                    };
                    $conteos[$clave]++;
                    $sociosPublicos[] = [
                        'socio_id' => $fila->socio_id,
                        'run' => $fila->socio?->run,
                        'condicion' => $fila->condicion->value,
                        'esperado_clp' => $fila->esperado_clp,
                    ];
                }
                $baseResumen = [
                    'base_version' => $base->version,
                    'estado' => $base->estado->value,
                    'fuente_ref' => $base->fuente_ref,
                    'documento_id' => $base->documento_id,
                    'registrado_at' => $base->created_at?->toIso8601String(),
                    'conteos' => $conteos,
                    'socios' => $sociosPublicos,
                ];
            }
        }

        $abonos = $conciliacion ? $this->abonosVigentes($conciliacion, $consultante) : [];
        $regularizaciones = $conciliacion ? $this->regularizacionesVigentes($conciliacion, $consultante) : [];

        $sociosEvaluacion = [];
        if ($conciliacion) {
            $sociosEvaluacion = ConciliacionDetalleSocio::query()
                ->with('socio.user')
                ->where('conciliacion_aporte_id', $conciliacion->id)
                ->orderBy('socio_id')
                ->get()
                ->map(fn (ConciliacionDetalleSocio $fila) => [
                    'socio_id' => $fila->socio_id,
                    'run' => $fila->socio?->run,
                    'nombre' => $fila->socio?->user?->name,
                    'esperado_clp' => $fila->esperado_clp,
                    'retenido_clp' => (int) $fila->retenido_clp,
                    'pago_directo_neto_clp' => (int) $fila->pago_directo_neto_clp,
                    'brecha_clp' => $fila->brecha_clp,
                    'estado' => $fila->estado->value,
                ])
                ->values()
                ->all();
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
            'regularizaciones' => $regularizaciones,
            'socios_evaluacion' => $sociosEvaluacion,
            'acciones' => [
                'registrar_base' => Gate::forUser($consultante)->allows('registrarBase', $periodo),
                'registrar_abono' => Gate::forUser($consultante)->allows('registrarAbono', $periodo),
                'registrar_regularizacion' => Gate::forUser($consultante)->allows('registrarRegularizacion', $periodo),
                'previsualizar_conciliacion' => Gate::forUser($consultante)->allows('previsualizarConciliacion', $periodo),
                'confirmar_conciliacion' => Gate::forUser($consultante)->allows('confirmarConciliacion', $periodo),
                'cargar_comprobante' => ComprobanteCargaOperativo::disponible()
                    && Gate::forUser($consultante)->allows('view', $periodo),
            ],
            'respaldos_base' => $this->respaldosBaseDemo(),
            'respaldos_referencia' => $this->respaldosReferenciaDemo(),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function abonosVigentes(ConciliacionAporte $c, User $consultante): array
    {
        $ids = DB::table('conciliacion_abonos')
            ->where('conciliacion_aporte_id', $c->id)
            ->pluck('abono_aporte_id');

        if ($ids->isEmpty()) {
            return [];
        }

        return AbonoAporte::query()
            ->with('movimiento')
            ->whereIn('id', $ids)
            ->orderBy('id')
            ->get()
            ->map(function (AbonoAporte $abono) use ($consultante) {
                return [
                    'id' => $abono->id,
                    'tipo' => $abono->tipo->value,
                    'movimiento_financiero_id' => $abono->movimiento_financiero_id,
                    'monto_clp' => $abono->monto_clp,
                    'fecha_efectiva' => $abono->fecha_efectiva->format('Y-m-d'),
                    'documento_id' => $abono->documento_id,
                    'medio' => $abono->movimiento?->medio,
                    'cuenta_id' => $abono->movimiento?->cuenta_id,
                    'referencia' => $abono->movimiento?->referencia,
                    'corrige_id' => $abono->corrige_id,
                    'motivo' => $abono->motivo,
                    'puede_revertir' => $this->puedeRevertirAbono($abono, $consultante),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function regularizacionesVigentes(ConciliacionAporte $c, User $consultante): array
    {
        $ids = DB::table('conciliacion_regularizaciones')
            ->where('conciliacion_aporte_id', $c->id)
            ->pluck('regularizacion_aporte_id');

        if ($ids->isEmpty()) {
            return [];
        }

        return RegularizacionAporte::query()
            ->with(['movimiento', 'socio.user'])
            ->whereIn('id', $ids)
            ->orderBy('id')
            ->get()
            ->map(function (RegularizacionAporte $reg) use ($consultante) {
                return [
                    'id' => $reg->id,
                    'tipo' => $reg->tipo->value,
                    'socio_id' => $reg->socio_id,
                    'run' => $reg->socio?->run,
                    'nombre' => $reg->socio?->user?->name,
                    'monto_clp' => $reg->monto_clp,
                    'fecha_efectiva' => $reg->fecha_efectiva->format('Y-m-d'),
                    'documento_id' => $reg->documento_id,
                    'referencia' => $reg->movimiento?->referencia,
                    'corrige_id' => $reg->corrige_id,
                    'motivo' => $reg->motivo,
                    'puede_revertir' => $this->puedeRevertirRegularizacion($reg, $consultante),
                ];
            })
            ->values()
            ->all();
    }

    private function puedeRevertirAbono(AbonoAporte $abono, User $consultante): bool
    {
        if ($abono->tipo === TipoAbonoAporte::Reverso) {
            return false;
        }

        if (AbonoAporte::query()->where('corrige_id', $abono->id)->exists()) {
            return false;
        }

        return Gate::forUser($consultante)->allows('revertir', $abono);
    }

    private function puedeRevertirRegularizacion(RegularizacionAporte $reg, User $consultante): bool
    {
        if ($reg->tipo === TipoRegularizacionAporte::Reverso) {
            return false;
        }

        if (RegularizacionAporte::query()->where('corrige_id', $reg->id)->exists()) {
            return false;
        }

        return Gate::forUser($consultante)->allows('revertir', $reg);
    }

    /**
     * @return list<array{documento_id: int, etiqueta: string, sintetico: bool}>
     */
    private function respaldosBaseDemo(): array
    {
        if (! AportesOperativo::disponible()) {
            return [];
        }

        return [
            [
                'documento_id' => 9100,
                'etiqueta' => 'Respaldo sintético demo · base incompleta (CU-04 E2E)',
                'sintetico' => true,
            ],
            [
                'documento_id' => 9200,
                'etiqueta' => 'Respaldo sintético demo · base verificable 4 %',
                'sintetico' => true,
            ],
            [
                'documento_id' => 9300,
                'etiqueta' => 'Respaldo sintético demo · obligado $375.000',
                'sintetico' => true,
            ],
        ];
    }

    private function respaldosReferenciaDemo(): array
    {
        if (! AportesOperativo::disponible()) {
            return [];
        }

        return [
            ['documento_id' => 5400, 'etiqueta' => 'Respaldo sintético demo · abono de planilla', 'sintetico' => true],
            ['documento_id' => 5410, 'etiqueta' => 'Respaldo sintético demo · pago directo S-02', 'sintetico' => true],
            ['documento_id' => 5420, 'etiqueta' => 'Respaldo sintético demo · pago directo S-03', 'sintetico' => true],
            ['documento_id' => 5600, 'etiqueta' => 'Respaldo sintético demo · reverso', 'sintetico' => true],
        ];
    }
}