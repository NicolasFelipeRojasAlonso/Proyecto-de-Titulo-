<?php

namespace App\Services\M06;

use App\Models\M06Liquidacion;
use App\Models\M06LiquidacionPartida;
use App\Models\M09OrdenPago;
use App\Models\Socio;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class M06LiquidacionAvanceService
{
    public function __construct(
        private readonly M06BonosAccesoM11 $acceso,
    ) {}

    /**
     * @return array{data: array<string, mixed>}
     */
    public function avance(User $actor, int $liquidacionId): array
    {
        $this->acceso->puedeConsultarAvance($actor);
        $liquidacion = $this->obligarLiquidacion($liquidacionId);
        $revisionId = (int) $liquidacion->revision_confirmada_id;
        if ($revisionId < 1) {
            throw new HttpException(422, 'Liquidación sin revisión confirmada.');
        }

        $partidas = M06LiquidacionPartida::query()
            ->with(['socio.user'])
            ->where('revision_id', $revisionId)
            ->orderBy('socio_id')
            ->get();

        $incluidas = $partidas->where('decision', 'INCLUIDO');
        $totalIncluido = (int) $incluidas->sum('importe_clp');
        $acreditado = (int) $liquidacion->importe_acreditado_clp;
        $pendiente = max(0, $totalIncluido - $acreditado);

        return [
            'data' => [
                'liquidacion_id' => (int) $liquidacion->id,
                'estado' => $liquidacion->estado,
                'periodo_clave' => $liquidacion->periodo_clave,
                'importe_total_clp' => $totalIncluido,
                'importe_acreditado_clp' => $acreditado,
                'importe_pendiente_clp' => $pendiente,
                'partidas' => $partidas->map(fn (M06LiquidacionPartida $p) => $this->proyectarAvancePartida($p))->values()->all(),
            ],
        ];
    }

    public function trasOrdenAcreditada(M09OrdenPago $orden): void
    {
        if ($orden->liquidacion_partida_id === null || $orden->estado !== 'PAGADO_ACREDITADO') {
            return;
        }

        DB::transaction(function () use ($orden) {
            $partida = M06LiquidacionPartida::query()->lockForUpdate()->find($orden->liquidacion_partida_id);
            if ($partida === null) {
                return;
            }
            if ($partida->acreditado_at !== null && (int) $partida->m09_orden_id === (int) $orden->id) {
                return;
            }

            $liquidacionId = (int) DB::table('m06_liquidacion_revisiones')
                ->where('id', $partida->revision_id)
                ->value('liquidacion_id');
            $liquidacion = M06Liquidacion::query()->lockForUpdate()->findOrFail($liquidacionId);

            if ($partida->acreditado_at === null) {
                $partida->m09_orden_id = $orden->id;
                $partida->acreditado_at = $orden->registrado_at ?? now();
                $partida->save();

                $liquidacion->importe_acreditado_clp = (int) $liquidacion->importe_acreditado_clp + (int) $orden->importe_clp;
            }

            $revisionId = (int) $liquidacion->revision_confirmada_id;
            $pendientes = M06LiquidacionPartida::query()
                ->where('revision_id', $revisionId)
                ->where('decision', 'INCLUIDO')
                ->whereNull('acreditado_at')
                ->count();

            if ($pendientes === 0) {
                $liquidacion->estado = 'PROCESADA';
            }

            $liquidacion->save();
        });
    }

    public function revertirAcreditacionPartida(M06LiquidacionPartida $partida, M09OrdenPago $orden): void
    {
        DB::transaction(function () use ($partida, $orden) {
            $partida = M06LiquidacionPartida::query()->lockForUpdate()->findOrFail($partida->id);
            if ($partida->acreditado_at === null) {
                return;
            }
            if ((int) $partida->m09_orden_id !== (int) $orden->id) {
                return;
            }

            $liquidacionId = (int) DB::table('m06_liquidacion_revisiones')
                ->where('id', $partida->revision_id)
                ->value('liquidacion_id');
            $liquidacion = M06Liquidacion::query()->lockForUpdate()->findOrFail($liquidacionId);

            $liquidacion->importe_acreditado_clp = max(0, (int) $liquidacion->importe_acreditado_clp - (int) $orden->importe_clp);
            if ($liquidacion->estado === 'PROCESADA') {
                $liquidacion->estado = 'CONFIRMADA';
            }

            $partida->acreditado_at = null;
            $partida->m09_orden_id = null;
            $partida->save();
            $liquidacion->save();
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function proyectarAvancePartida(M06LiquidacionPartida $p): array
    {
        $orden = $p->m09_orden_id !== null
            ? M09OrdenPago::query()->find($p->m09_orden_id)
            : null;

        return [
            'partida_id' => (int) $p->id,
            'socio_id' => (int) $p->socio_id,
            'nombre' => $p->socio?->user?->name,
            'decision' => $p->decision,
            'importe_clp' => (int) $p->importe_clp,
            'entrega_id' => $p->m09_entrega_id,
            'orden_id' => $p->m09_orden_id,
            'orden_estado' => $orden?->estado,
            'acreditado' => $p->acreditado_at !== null,
            'importe_acreditado_clp' => $p->acreditado_at !== null ? (int) $p->importe_clp : 0,
        ];
    }

    private function obligarLiquidacion(int $id): M06Liquidacion
    {
        $l = M06Liquidacion::query()->find($id);
        if ($l === null) {
            throw new HttpException(404);
        }

        return $l;
    }
}