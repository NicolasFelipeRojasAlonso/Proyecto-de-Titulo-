<?php

namespace App\Services\M06;

use App\Exceptions\M11ConflictoException;
use App\Models\M06Liquidacion;
use App\Models\M06LiquidacionPartida;
use App\Models\M09EntregaBeneficio;
use App\Models\M09OrdenPago;
use App\Models\M11MutacionIdempotencia;
use App\Models\User;
use App\Services\M09\M09OrdenPagoBeneficioService;
use App\Services\M09\RegistrarEntregaLiquidacionPartidaService;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class M06LiquidacionDespachoService
{
    private const ACCION_PROCESAR = 'M06_PROCESAR_DESPACHO';

    private const RECURSO_LIQ = 'm06_liquidacion';

    public function __construct(
        private readonly M06BonosAccesoM11 $acceso,
        private readonly M06BonosAuditoriaRegistro $auditoria,
        private readonly RegistrarEntregaLiquidacionPartidaService $entregaRegistrar,
        private readonly M09OrdenPagoBeneficioService $finanzas,
        private readonly M06LiquidacionAvanceService $avance,
    ) {}

    /**
     * @return array{status: int, body: array<string, mixed>}
     */
    public function procesar(User $actor, int $liquidacionId, string $idempotencyKey): array
    {
        $this->acceso->puedeDespachar($actor);
        $clave = trim($idempotencyKey);
        if ($clave === '') {
            throw new HttpException(422, 'Idempotency-Key es obligatoria.');
        }

        $previo = M11MutacionIdempotencia::query()
            ->where('actor_id', $actor->id)
            ->where('accion', self::ACCION_PROCESAR)
            ->where('recurso_tipo', self::RECURSO_LIQ)
            ->where('recurso_id', $liquidacionId)
            ->where('clave', $clave)
            ->first();
        if ($previo !== null) {
            return ['status' => (int) $previo->http_status, 'body' => $previo->resultado];
        }

        $liquidacion = M06Liquidacion::query()->find($liquidacionId);
        if ($liquidacion === null) {
            throw new HttpException(404);
        }
        if (! in_array($liquidacion->estado, ['CONFIRMADA', 'PROCESADA'], true)) {
            throw new M11ConflictoException('ESTADO_INVALIDO', 'Solo se despacha una liquidación confirmada.');
        }
        if ($liquidacion->estado === 'PROCESADA') {
            $body = $this->avance->avance($actor, $liquidacionId);

            return ['status' => 200, 'body' => $body];
        }

        $revisionId = (int) $liquidacion->revision_confirmada_id;
        if ($revisionId < 1) {
            throw new HttpException(422, 'Sin revisión confirmada.');
        }

        $movsAntes = DB::table('movimientos_financieros')->count();

        $resultado = DB::transaction(function () use ($actor, $liquidacion, $revisionId, $movsAntes) {
            $partidas = M06LiquidacionPartida::query()
                ->where('revision_id', $revisionId)
                ->where('decision', 'INCLUIDO')
                ->lockForUpdate()
                ->get();

            $entregasNuevas = 0;
            $entregasRecuperadas = 0;

            foreach ($partidas as $partida) {
                if (! $partida->congelada) {
                    throw new M11ConflictoException('ESTADO_INVALIDO', 'Partida incluida sin congelar.');
                }

                $yaExistia = $partida->m09_entrega_id !== null
                    || M09EntregaBeneficio::query()->where('liquidacion_partida_id', $partida->id)->exists();
                $entrega = $this->entregaRegistrar->registrarSiAusente($liquidacion, $partida);
                if (! $yaExistia) {
                    $entregasNuevas++;
                } elseif ($entrega->estado === 'PENDIENTE_M09') {
                    $entregasRecuperadas++;
                }

                if ($entrega->estado === 'FALLIDO_M09') {
                    $entrega->estado = 'PENDIENTE_M09';
                    $entrega->save();
                }
            }

            $operacionId = hash('sha256', 'M06|DESPACHO|'.$liquidacion->id);
            $this->auditoria->registrar('LIQUIDACION_DESPACHADA', $actor->id, [
                'liquidacion_id' => $liquidacion->id,
                'entregas_nuevas' => $entregasNuevas,
                'entregas_recuperadas' => $entregasRecuperadas,
                'partidas' => $partidas->count(),
            ], (string) $liquidacion->id, $operacionId);

            if (DB::table('movimientos_financieros')->count() !== $movsAntes) {
                throw new \RuntimeException('Despachar no debe alterar caja.');
            }

            return $this->avance->avance($actor, $liquidacion->id);
        });

        $this->persistirIdempotencia($actor, $clave, $liquidacionId, 200, $resultado);

        return ['status' => 200, 'body' => $resultado];
    }

    /**
     * Reprocesa órdenes pendientes de recepción M09 (reintento explícito tras despacho).
     *
     * @return array{recibidas: list<int>}
     */
    public function reprocesarEntregasPendientes(User $actor, int $liquidacionId): array
    {
        $this->acceso->puedeDespachar($actor);
        $liquidacion = M06Liquidacion::query()->findOrFail($liquidacionId);
        $revisionId = (int) $liquidacion->revision_confirmada_id;
        $partidas = M06LiquidacionPartida::query()
            ->where('revision_id', $revisionId)
            ->where('decision', 'INCLUIDO')
            ->whereNotNull('m09_entrega_id')
            ->get();

        $recibidas = [];
        foreach ($partidas as $partida) {
            $entregaId = (int) $partida->m09_entrega_id;
            $entrega = M09EntregaBeneficio::query()->find($entregaId);
            if ($entrega === null || $entrega->estado !== 'PENDIENTE_M09') {
                continue;
            }
            if (M09OrdenPago::query()->where('entrega_beneficio_id', $entregaId)->exists()) {
                continue;
            }
            $res = $this->finanzas->recibirEntrega($actor, $entregaId, 'm06-repro-'.$entregaId);
            if ($res['status'] === 201 || $res['status'] === 200) {
                $ordenId = (int) ($res['body']['data']['orden_id'] ?? 0);
                if ($ordenId > 0) {
                    $partida->m09_orden_id = $ordenId;
                    $partida->save();
                    $recibidas[] = $ordenId;
                }
            }
        }

        return ['recibidas' => $recibidas];
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function persistirIdempotencia(User $actor, string $clave, int $liquidacionId, int $status, array $body): void
    {
        M11MutacionIdempotencia::query()->create([
            'clave' => $clave,
            'actor_id' => $actor->id,
            'accion' => self::ACCION_PROCESAR,
            'recurso_tipo' => self::RECURSO_LIQ,
            'recurso_id' => $liquidacionId,
            'http_status' => $status,
            'resultado' => $body,
        ]);
    }
}