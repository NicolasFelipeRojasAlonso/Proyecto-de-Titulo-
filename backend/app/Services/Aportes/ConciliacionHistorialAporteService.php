<?php

namespace App\Services\Aportes;

use App\Enums\TipoAbonoAporte;
use App\Enums\TipoRegularizacionAporte;
use App\Models\AbonoAporte;
use App\Models\AporteEvento;
use App\Models\ConciliacionAporte;
use App\Models\ConciliacionDetalleSocio;
use App\Models\PeriodoAporte;
use App\Models\ImportacionDescuento;
use App\Models\RegularizacionAporte;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

final class ConciliacionHistorialAporteService
{
    public function __construct(
        private readonly AutorizarDescargaDocumentoAporteService $autorizarDescarga,
        private readonly DocumentoPrivadoAporteResolver $documentoResolver,
    ) {}
    public function listar(PeriodoAporte $periodo, int $page, int $perPage): LengthAwarePaginator
    {
        $perPage = min(max($perPage, 1), 100);
        $vigente = (int) $periodo->version_vigente;

        $paginator = ConciliacionAporte::query()
            ->where('periodo_aporte_id', $periodo->id)
            ->orderByDesc('version')
            ->paginate($perPage, ['*'], 'page', $page);

        $paginator->getCollection()->transform(function (ConciliacionAporte $c) use ($vigente, $periodo) {
            return $this->filaListado($c, $periodo, $vigente);
        });

        return $paginator;
    }

  /**
   * @return array<string, mixed>
   */
    public function detalle(PeriodoAporte $periodo, int $version, ?User $actor = null): array
    {
        $conciliacion = ConciliacionAporte::query()
            ->where('periodo_aporte_id', $periodo->id)
            ->where('version', $version)
            ->first();

        if (! $conciliacion) {
            abort(404);
        }

        return $this->payloadDetalle($conciliacion, $periodo, $actor);
    }

    /**
     * @return array<string, mixed>
     */
    private function filaListado(ConciliacionAporte $c, PeriodoAporte $periodo, int $vigente): array
    {
        $actor = User::query()->find($c->creado_por);
        $evento = $this->eventoPrincipalParaVersion($periodo->id, (int) $c->version);

        return [
            'periodo' => $periodo->periodo->format('Y-m'),
            'version' => (int) $c->version,
            'version_anterior' => $c->version_anterior !== null ? (int) $c->version_anterior : null,
            'es_vigente' => (int) $c->version === $vigente,
            'estado' => $c->estado->value,
            'total_nomina_clp' => (int) $c->total_nomina_clp,
            'total_abono_clp' => (int) $c->total_abono_clp,
            'total_directos_clp' => (int) $c->total_directos_clp,
            'diferencia_global_clp' => $c->diferencia_global_clp !== null ? (int) $c->diferencia_global_clp : null,
            'registrado_at' => $c->created_at?->toIso8601String(),
            'revisado_at' => $c->revisado_at?->toIso8601String(),
            'actor' => $actor ? [
                'id' => $actor->id,
                'nombre' => $actor->name,
            ] : null,
            'evento' => $evento,
            'evaluacion_individual' => ConciliacionDetalleSocio::query()
                ->where('conciliacion_aporte_id', $c->id)
                ->exists()
                ? 'persistida'
                : 'pendiente',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function payloadDetalle(ConciliacionAporte $c, PeriodoAporte $periodo, ?User $consultante = null): array
    {
        $vigente = (int) $periodo->version_vigente;
        $actor = User::query()->find($c->creado_por);
        $evaluacionPersistida = ConciliacionDetalleSocio::query()
            ->where('conciliacion_aporte_id', $c->id)
            ->exists();

        $socios = [];
        if ($evaluacionPersistida) {
            $socios = ConciliacionDetalleSocio::query()
                ->with('socio.user')
                ->where('conciliacion_aporte_id', $c->id)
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

        $abonos = $this->abonosEnSnapshot($c);
        $regularizaciones = $this->regularizacionesEnSnapshot($c);
        $eventos = $this->eventosParaVersion($periodo->id, (int) $c->version);

        return [
            'periodo' => $periodo->periodo->format('Y-m'),
            'version' => (int) $c->version,
            'version_anterior' => $c->version_anterior !== null ? (int) $c->version_anterior : null,
            'es_vigente' => (int) $c->version === $vigente,
            'estado' => $c->estado->value,
            'total_nomina_clp' => (int) $c->total_nomina_clp,
            'total_abono_clp' => (int) $c->total_abono_clp,
            'total_directos_clp' => (int) $c->total_directos_clp,
            'diferencia_global_clp' => $c->diferencia_global_clp !== null ? (int) $c->diferencia_global_clp : null,
            'huella' => $c->huella,
            'registrado_at' => $c->created_at?->toIso8601String(),
            'revisado_at' => $c->revisado_at?->toIso8601String(),
            'actor' => $actor ? [
                'id' => $actor->id,
                'nombre' => $actor->name,
            ] : null,
            'evaluacion_individual' => $evaluacionPersistida ? 'persistida' : 'pendiente',
            'socios' => $socios,
            'abonos' => $abonos,
            'regularizaciones' => $regularizaciones,
            'eventos' => $eventos,
            'respaldo_nomina' => $this->respaldoNomina($c, $consultante),
            'respaldos_financieros' => $this->respaldosFinancieros($c, $consultante),
        ];
    }

    /**
     * @return array{documento_id: int, tipo: string, nombre: string}|null
     */
    private function respaldoNomina(ConciliacionAporte $c, ?User $actor): ?array
    {
        if ($actor === null) {
            return null;
        }

        $importacion = ImportacionDescuento::query()->find($c->importacion_descuento_id);
        if (! $importacion) {
            return null;
        }

        $descriptor = $this->documentoResolver->resolver(
            (int) $importacion->id,
            TipoDocumentoAporteDescargable::NOMINA_XLSX,
        );
        if ($descriptor === null || ! $this->autorizarDescarga->puedeExponerEnlace($actor, $descriptor)) {
            return null;
        }

        return [
            'documento_id' => (int) $importacion->id,
            'tipo' => TipoDocumentoAporteDescargable::NOMINA_XLSX,
            'nombre' => $importacion->nombre_original,
        ];
    }

    /**
     * @return list<array{documento_id: int, tipo: string, nombre: string, abono_id?: int, regularizacion_id?: int}>
     */
    private function respaldosFinancieros(ConciliacionAporte $c, ?User $actor): array
    {
        if ($actor === null) {
            return [];
        }

        $items = [];
        foreach ($this->abonosEnSnapshot($c) as $abono) {
            $docId = (int) ($abono['documento_id'] ?? 0);
            if ($docId < 1) {
                continue;
            }
            $tipo = ($abono['tipo'] ?? '') === TipoAbonoAporte::Reverso->value
                ? TipoDocumentoAporteDescargable::COMPROBANTE_REVERSO
                : TipoDocumentoAporteDescargable::COMPROBANTE_ABONO;
            $descriptor = $this->documentoResolver->resolver($docId, $tipo);
            if ($descriptor === null || ! $this->autorizarDescarga->puedeExponerEnlace($actor, $descriptor)) {
                continue;
            }
            $items[] = [
                'documento_id' => $docId,
                'tipo' => $tipo,
                'nombre' => $descriptor['nombre_descarga'],
                'abono_id' => (int) $abono['id'],
            ];
        }

        foreach ($this->regularizacionesEnSnapshot($c) as $reg) {
            $docId = (int) ($reg['documento_id'] ?? 0);
            if ($docId < 1) {
                continue;
            }
            $tipo = ($reg['tipo'] ?? '') === TipoRegularizacionAporte::Reverso->value
                ? TipoDocumentoAporteDescargable::COMPROBANTE_REVERSO
                : TipoDocumentoAporteDescargable::COMPROBANTE_REGULARIZACION;
            $descriptor = $this->documentoResolver->resolver($docId, $tipo);
            if ($descriptor === null || ! $this->autorizarDescarga->puedeExponerEnlace($actor, $descriptor)) {
                continue;
            }
            $items[] = [
                'documento_id' => $docId,
                'tipo' => $tipo,
                'nombre' => $descriptor['nombre_descarga'],
                'regularizacion_id' => (int) $reg['id'],
            ];
        }

        return $items;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function abonosEnSnapshot(ConciliacionAporte $c): array
    {
        $ids = DB::table('conciliacion_abonos')
            ->where('conciliacion_aporte_id', $c->id)
            ->pluck('abono_aporte_id');

        if ($ids->isEmpty()) {
            return [];
        }

        return AbonoAporte::query()
            ->whereIn('id', $ids)
            ->orderBy('id')
            ->get()
            ->map(fn (AbonoAporte $a) => [
                'id' => $a->id,
                'tipo' => $a->tipo->value,
                'corrige_id' => $a->corrige_id,
                'monto_clp' => (int) $a->monto_clp,
                'fecha_efectiva' => $a->fecha_efectiva->format('Y-m-d'),
                'documento_id' => (int) $a->documento_id,
                'motivo' => $a->motivo,
                'movimiento_financiero_id' => $a->movimiento_financiero_id,
                'signo' => $a->tipo === TipoAbonoAporte::Reverso ? -1 : 1,
            ])
            ->values()
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function regularizacionesEnSnapshot(ConciliacionAporte $c): array
    {
        $ids = DB::table('conciliacion_regularizaciones')
            ->where('conciliacion_aporte_id', $c->id)
            ->pluck('regularizacion_aporte_id');

        if ($ids->isEmpty()) {
            return [];
        }

        return RegularizacionAporte::query()
            ->with('socio.user')
            ->whereIn('id', $ids)
            ->orderBy('id')
            ->get()
            ->map(fn (RegularizacionAporte $r) => [
                'id' => $r->id,
                'socio_id' => $r->socio_id,
                'run' => $r->socio?->run,
                'nombre' => $r->socio?->user?->name,
                'tipo' => $r->tipo->value,
                'corrige_id' => $r->corrige_id,
                'monto_clp' => (int) $r->monto_clp,
                'fecha_efectiva' => $r->fecha_efectiva->format('Y-m-d'),
                'documento_id' => (int) $r->documento_id,
                'motivo' => $r->motivo,
                'movimiento_financiero_id' => $r->movimiento_financiero_id,
                'signo' => $r->tipo === TipoRegularizacionAporte::Reverso ? -1 : 1,
            ])
            ->values()
            ->all();
    }

    /**
     * @return array{codigo: string, motivo: ?string, registrado_at: ?string}|null
     */
    private function eventoPrincipalParaVersion(int $periodoId, int $version): ?array
    {
        $eventos = $this->eventosParaVersion($periodoId, $version);

        return $eventos[0] ?? null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function eventosParaVersion(int $periodoId, int $version): array
    {
        return AporteEvento::query()
            ->where('periodo_aporte_id', $periodoId)
            ->where(function ($q) use ($version) {
                $q->where('detalle->version', $version)
                    ->orWhere('detalle->version_periodo', $version);
            })
            ->orderByDesc('id')
            ->get()
            ->map(fn (AporteEvento $e) => [
                'codigo' => $e->codigo,
                'registrado_at' => $e->created_at?->toIso8601String(),
                'motivo' => isset($e->detalle['motivo']) ? (string) $e->detalle['motivo'] : null,
                'detalle' => $this->detalleEventoPublico($e->detalle ?? []),
            ])
            ->values()
            ->all();
    }

    /**
     * @param array<string, mixed> $detalle
     * @return array<string, mixed>
     */
    private function detalleEventoPublico(array $detalle): array
    {
        unset($detalle['motivo']);
        $permitidos = [
            'version', 'version_periodo', 'estado', 'monto_clp', 'socio_id',
            'abono_id', 'abono_original_id', 'abono_reverso_id',
            'regularizacion_id', 'regularizacion_original_id', 'regularizacion_reverso_id',
            'movimiento_financiero_id', 'movimiento_contramovimiento_id', 'movimiento_original_id',
            'tipo', 'diferencia_global_clp',
        ];

        return array_intersect_key($detalle, array_flip($permitidos));
    }
}