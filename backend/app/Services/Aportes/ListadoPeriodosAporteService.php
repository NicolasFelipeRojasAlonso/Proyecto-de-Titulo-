<?php

namespace App\Services\Aportes;

use App\Enums\EstadoConciliacionAporte;
use App\Models\AporteEvento;
use App\Models\ConciliacionAporte;
use App\Models\PeriodoAporte;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class ListadoPeriodosAporteService
{
    public function listar(
        ?string $periodoDesde,
        ?string $periodoHasta,
        ?EstadoConciliacionAporte $estado,
        int $page,
        int $perPage,
    ): LengthAwarePaginator {
        $perPage = min(max($perPage, 1), 100);
        $page = max($page, 1);

        $query = PeriodoAporte::query()->orderByDesc('periodo');

        if ($periodoDesde !== null) {
            $desde = Carbon::createFromFormat('Y-m-d', $periodoDesde.'-01')->startOfDay();
            $query->where('periodo', '>=', $desde);
        }

        if ($periodoHasta !== null) {
            $hasta = Carbon::createFromFormat('Y-m-d', $periodoHasta.'-01')->startOfDay();
            $query->where('periodo', '<=', $hasta);
        }

        if ($estado !== null) {
            $query->whereIn('periodos_aporte.id', function ($sub) use ($estado) {
                $sub->select('ca_filtro.periodo_aporte_id')
                    ->from('conciliaciones_aporte as ca_filtro')
                    ->join('periodos_aporte as pa_filtro', 'pa_filtro.id', '=', 'ca_filtro.periodo_aporte_id')
                    ->whereColumn('ca_filtro.version', 'pa_filtro.version_vigente')
                    ->where('pa_filtro.version_vigente', '>', 0)
                    ->where('ca_filtro.estado', $estado->value);
            });
        }

        $paginator = $query->paginate($perPage, ['*'], 'page', $page);

        $periodoIds = $paginator->getCollection()->pluck('id')->all();
        $conciliacionesVigentes = $this->conciliacionesVigentesPorPeriodo($periodoIds);

        $paginator->getCollection()->transform(function (PeriodoAporte $periodo) use ($conciliacionesVigentes) {
            return $this->filaListado($periodo, $conciliacionesVigentes[$periodo->id] ?? null);
        });

        return $paginator;
    }

    /**
     * @param list<int> $periodoIds
     * @return array<int, ConciliacionAporte>
     */
    private function conciliacionesVigentesPorPeriodo(array $periodoIds): array
    {
        if ($periodoIds === []) {
            return [];
        }

        $filas = ConciliacionAporte::query()
            ->join('periodos_aporte', 'periodos_aporte.id', '=', 'conciliaciones_aporte.periodo_aporte_id')
            ->whereIn('periodos_aporte.id', $periodoIds)
            ->whereColumn('conciliaciones_aporte.version', 'periodos_aporte.version_vigente')
            ->where('periodos_aporte.version_vigente', '>', 0)
            ->select('conciliaciones_aporte.*')
            ->get();

        $map = [];
        foreach ($filas as $c) {
            $map[(int) $c->periodo_aporte_id] = $c;
        }

        return $map;
    }

    /**
     * @return array<string, mixed>
     */
    private function filaListado(PeriodoAporte $periodo, ?ConciliacionAporte $vigente): array
    {
        $mes = $periodo->periodo->format('Y-m');
        $versionPeriodo = (int) $periodo->version_vigente;
        $snapshotDisponible = $versionPeriodo > 0 && $vigente !== null;

        if (! $snapshotDisponible) {
            return [
                'periodo' => $mes,
                'version_vigente' => $versionPeriodo > 0 ? $versionPeriodo : null,
                'snapshot_disponible' => false,
                'estado' => null,
                'total_nomina_clp' => null,
                'total_abono_clp' => null,
                'total_directos_clp' => null,
                'diferencia_global_clp' => null,
                'ultima_actividad' => $this->ultimaActividadSinSnapshot($periodo->id),
            ];
        }

        return [
            'periodo' => $mes,
            'version_vigente' => (int) $vigente->version,
            'snapshot_disponible' => true,
            'estado' => $vigente->estado->value,
            'total_nomina_clp' => (int) $vigente->total_nomina_clp,
            'total_abono_clp' => (int) $vigente->total_abono_clp,
            'total_directos_clp' => (int) $vigente->total_directos_clp,
            'diferencia_global_clp' => $vigente->diferencia_global_clp !== null
                ? (int) $vigente->diferencia_global_clp
                : null,
            'ultima_actividad' => $this->ultimaActividadVersion($periodo->id, (int) $vigente->version, $vigente),
        ];
    }

    /**
     * @return array{codigo: string, registrado_at: string|null}|null
     */
    private function ultimaActividadVersion(int $periodoId, int $version, ConciliacionAporte $conciliacion): ?array
    {
        $evento = AporteEvento::query()
            ->where('periodo_aporte_id', $periodoId)
            ->where(function ($q) use ($version) {
                $q->where('detalle->version', $version)
                    ->orWhere('detalle->version_periodo', $version);
            })
            ->orderByDesc('id')
            ->first();

        if ($evento) {
            return [
                'codigo' => $evento->codigo,
                'registrado_at' => $evento->created_at?->toIso8601String(),
            ];
        }

        $marca = $conciliacion->revisado_at ?? $conciliacion->created_at;
        if ($marca === null) {
            return null;
        }

        return [
            'codigo' => 'CONCILIACION_VIGENTE',
            'registrado_at' => $marca->toIso8601String(),
        ];
    }

    /**
     * @return array{codigo: string, registrado_at: string|null}|null
     */
    private function ultimaActividadSinSnapshot(int $periodoId): ?array
    {
        $evento = AporteEvento::query()
            ->where('periodo_aporte_id', $periodoId)
            ->orderByDesc('id')
            ->first();

        if (! $evento) {
            return null;
        }

        return [
            'codigo' => $evento->codigo,
            'registrado_at' => $evento->created_at?->toIso8601String(),
        ];
    }
}