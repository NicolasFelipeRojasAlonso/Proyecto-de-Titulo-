<?php

namespace App\Services\M07;

use App\Enums\EstadoIndividualConciliacion;
use App\Models\ConciliacionAporte;
use App\Models\ConciliacionDetalleSocio;
use App\Models\PeriodoAporte;
use App\Models\Socio;
use App\Support\AportesOperativo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Proyección M07 → M10 (solo campos autorizados al socio).
 */
final class AporteIndividualCartolaProyeccionService
{
    public function integracionDisponible(): bool
    {
        return AportesOperativo::disponible();
    }

    /**
     * @return array{estado: string, revision_cartola: string|null}
     */
    public function resumenSeccion(Socio $socio, int $anio): array
    {
        if (! $this->integracionDisponible()) {
            return ['estado' => 'INTEGRACION_DESHABILITADA', 'revision_cartola' => null];
        }

        return [
            'estado' => 'DISPONIBLE',
            'revision_cartola' => $this->revisionCartola($socio, $anio),
        ];
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array<string, mixed>}
     */
    public function listar(
        Socio $socio,
        int $anio,
        ?int $mes,
        ?string $estadoFiltro,
        int $page,
        int $perPage,
        ?string $revisionEsperada,
    ): array {
        if (! $this->integracionDisponible()) {
            return [
                'data' => [],
                'meta' => [
                    'estado' => 'INTEGRACION_DESHABILITADA',
                    'total' => 0,
                    'current_page' => $page,
                    'per_page' => $perPage,
                ],
            ];
        }

        $revisionActual = $this->revisionCartola($socio, $anio);
        if ($page > 1 && $revisionEsperada !== null && $revisionEsperada !== '' && ! hash_equals($revisionActual, $revisionEsperada)) {
            throw new CartolaRevisionObsoletaException($revisionActual);
        }

        $filas = $this->periodosEnAnio($anio, $mes)
            ->map(fn (PeriodoAporte $p) => $this->proyectarPeriodo($socio, $p))
            ->filter(function (array $row) use ($estadoFiltro) {
                if ($estadoFiltro === null || $estadoFiltro === '') {
                    return true;
                }

                return $row['estado_cartola'] === strtoupper($estadoFiltro);
            })
            ->sortByDesc('periodo')
            ->values();

        $total = $filas->count();
        $slice = $filas->forPage($page, $perPage)->values()->all();

        return [
            'data' => $slice,
            'meta' => [
                'current_page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'revision_cartola' => $revisionActual,
                'estado' => 'DISPONIBLE',
            ],
        ];
    }

    /**
     * @return Collection<int, PeriodoAporte>
     */
    private function periodosEnAnio(int $anio, ?int $mes): Collection
    {
        $query = PeriodoAporte::query()->whereYear('periodo', $anio);
        if ($mes !== null && $mes >= 1 && $mes <= 12) {
            $query->whereMonth('periodo', $mes);
        }

        return $query->orderByDesc('periodo')->get();
    }

    /**
     * @return array<string, mixed>
     */
    public function proyectarPeriodo(Socio $socio, PeriodoAporte $periodo): array
    {
        $concVigente = ConciliacionAporte::query()
            ->where('periodo_aporte_id', $periodo->id)
            ->where('version', (int) $periodo->version_vigente)
            ->first();

        $detalleVigente = $concVigente
            ? ConciliacionDetalleSocio::query()
                ->where('conciliacion_aporte_id', $concVigente->id)
                ->where('socio_id', $socio->id)
                ->first()
            : null;

        $ultimaPublicacion = $this->ultimaPublicacionConfirmada($socio, (int) $periodo->id);

        if ($detalleVigente !== null) {
            return $this->filaPublicada($periodo, $concVigente, $detalleVigente, false);
        }

        if ($ultimaPublicacion !== null) {
            return $this->filaEnRevision($periodo, $ultimaPublicacion);
        }

        return [
            'periodo' => $periodo->periodo->format('Y-m'),
            'estado_cartola' => 'SIN_PUBLICACION',
            'estado_etiqueta' => 'Sin publicación',
            'monto_propio_clp' => null,
            'monto_ultimo_publicado_clp' => null,
            'estado_individual' => null,
            'version_publicada' => null,
            'publicado_at' => null,
            'en_revision' => false,
        ];
    }

    /**
     * @return array{detalle: ConciliacionDetalleSocio, conciliacion: ConciliacionAporte}|null
     */
    private function ultimaPublicacionConfirmada(Socio $socio, int $periodoAporteId): ?array
    {
        $detalle = ConciliacionDetalleSocio::query()
            ->where('socio_id', $socio->id)
            ->whereHas('conciliacion', function ($q) use ($periodoAporteId) {
                $q->where('periodo_aporte_id', $periodoAporteId);
            })
            ->with('conciliacion')
            ->get()
            ->sortByDesc(fn (ConciliacionDetalleSocio $d) => $d->conciliacion?->version ?? 0)
            ->first();

        if ($detalle === null || $detalle->conciliacion === null) {
            return null;
        }

        return ['detalle' => $detalle, 'conciliacion' => $detalle->conciliacion];
    }

    /**
     * @return array<string, mixed>
     */
    private function filaPublicada(
        PeriodoAporte $periodo,
        ConciliacionAporte $conciliacion,
        ConciliacionDetalleSocio $detalle,
        bool $enRevision,
    ): array {
        return [
            'periodo' => $periodo->periodo->format('Y-m'),
            'estado_cartola' => $enRevision ? 'EN_REVISION' : 'PUBLICADO',
            'estado_etiqueta' => $enRevision ? 'En revisión' : $this->etiquetaIndividual($detalle->estado),
            'monto_propio_clp' => (int) $detalle->retenido_clp,
            'monto_ultimo_publicado_clp' => $enRevision ? (int) $detalle->retenido_clp : null,
            'estado_individual' => $detalle->estado->value,
            'version_publicada' => (int) $conciliacion->version,
            'publicado_at' => $conciliacion->revisado_at?->toIso8601String()
                ?? $conciliacion->created_at?->toIso8601String(),
            'en_revision' => $enRevision,
        ];
    }

    /**
     * @param  array{detalle: ConciliacionDetalleSocio, conciliacion: ConciliacionAporte}  $ultima
     * @return array<string, mixed>
     */
    private function filaEnRevision(PeriodoAporte $periodo, array $ultima): array
    {
        return [
            'periodo' => $periodo->periodo->format('Y-m'),
            'estado_cartola' => 'EN_REVISION',
            'estado_etiqueta' => 'En revisión',
            'monto_propio_clp' => null,
            'monto_ultimo_publicado_clp' => (int) $ultima['detalle']->retenido_clp,
            'estado_individual' => $ultima['detalle']->estado->value,
            'version_publicada' => (int) $ultima['conciliacion']->version,
            'publicado_at' => $ultima['conciliacion']->revisado_at?->toIso8601String(),
            'en_revision' => true,
        ];
    }

    private function etiquetaIndividual(EstadoIndividualConciliacion $estado): string
    {
        return match ($estado) {
            EstadoIndividualConciliacion::AlDia => 'Al día',
            EstadoIndividualConciliacion::DiferenciaIndividual => 'Diferencia individual',
            EstadoIndividualConciliacion::PendienteAbono => 'Pendiente de abono',
            EstadoIndividualConciliacion::SinDescuento => 'Sin descuento',
            EstadoIndividualConciliacion::SinObligacion => 'Sin obligación',
            EstadoIndividualConciliacion::SinBaseVerificable => 'Sin base verificable',
        };
    }

    public function revisionCartola(Socio $socio, int $anio): string
    {
        $versiones = DB::table('periodos_aporte')
            ->whereYear('periodo', $anio)
            ->pluck('version_vigente', 'id');

        $maxDetalle = DB::table('conciliacion_detalle_socio as d')
            ->join('conciliaciones_aporte as c', 'c.id', '=', 'd.conciliacion_aporte_id')
            ->join('periodos_aporte as p', 'p.id', '=', 'c.periodo_aporte_id')
            ->where('d.socio_id', $socio->id)
            ->whereYear('p.periodo', $anio)
            ->max('d.updated_at');

        return hash('sha256', 'cartola-aportes|'.$socio->id.'|'.$anio.'|'.json_encode($versiones).'|'.($maxDetalle ?? 'vacio'));
    }
}