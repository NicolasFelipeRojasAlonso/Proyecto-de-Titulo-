<?php

namespace App\Services\M06;

use App\Exceptions\M11ConflictoException;
use App\Models\M06Liquidacion;
use App\Models\M06LiquidacionPartida;
use App\Models\M09OrdenPago;
use App\Models\M11MutacionIdempotencia;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class M06LiquidacionPartidaCierreSinPagoService
{
    private const ACCION = 'M06_CERRAR_PARTIDA_SIN_PAGO';

    private const RECURSO = 'm06_liquidacion_partida';

    public function __construct(
        private readonly M06BonosAccesoM11 $acceso,
        private readonly M06BonosAuditoriaRegistro $auditoria,
    ) {}

    /**
     * @return array{status: int, body: array<string, mixed>}
     */
    public function cerrar(
        User $actor,
        int $liquidacionId,
        int $partidaId,
        int $versionLiquidacionEsperada,
        string $motivo,
        string $idempotencyKey,
    ): array {
        $this->acceso->puedeDespachar($actor);
        $clave = trim($idempotencyKey);
        if ($clave === '') {
            throw new HttpException(422, 'Idempotency-Key es obligatoria.');
        }
        $motivoLimpio = trim($motivo);
        if (strlen($motivoLimpio) < 8 || strlen($motivoLimpio) > 500) {
            throw new HttpException(422, 'El motivo debe tener entre 8 y 500 caracteres.');
        }

        $previo = M11MutacionIdempotencia::query()
            ->where('actor_id', $actor->id)
            ->where('accion', self::ACCION)
            ->where('recurso_tipo', self::RECURSO)
            ->where('recurso_id', $partidaId)
            ->where('clave', $clave)
            ->first();
        if ($previo !== null) {
            return ['status' => (int) $previo->http_status, 'body' => $previo->resultado];
        }

        $liquidacion = M06Liquidacion::query()->find($liquidacionId);
        if ($liquidacion === null || (int) $liquidacion->version !== $versionLiquidacionEsperada) {
            throw new M11ConflictoException('VERSION_OBSOLETA', 'La versión del lote no coincide.');
        }
        if ($liquidacion->estado !== 'CONFIRMADA' && $liquidacion->estado !== 'PROCESADA') {
            throw new M11ConflictoException('ESTADO_INVALIDO', 'Solo partidas de lotes confirmados admiten cierre sin pago.');
        }

        $partida = M06LiquidacionPartida::query()->find($partidaId);
        if ($partida === null) {
            throw new HttpException(404);
        }
        $revisionConfirmada = (int) $liquidacion->revision_confirmada_id;
        if ((int) $partida->revision_id !== $revisionConfirmada) {
            throw new M11ConflictoException('PARTIDA_NO_VIGENTE', 'La partida no pertenece a la revisión confirmada.');
        }
        if ($partida->decision !== 'INCLUIDO') {
            throw new M11ConflictoException('ESTADO_INVALIDO', 'Solo partidas incluidas admiten cierre sin pago.');
        }
        if ($partida->acreditado_at !== null) {
            throw new M11ConflictoException('ESTADO_INVALIDO', 'La partida ya fue acreditada.');
        }
        if ($partida->cerrada_sin_pago_at !== null) {
            $body = ['data' => $this->proyectar($partida)];

            return ['status' => 200, 'body' => $body];
        }

        $orden = $partida->m09_orden_id !== null
            ? M09OrdenPago::query()->find($partida->m09_orden_id)
            : M09OrdenPago::query()->where('liquidacion_partida_id', $partida->id)->first();

        if ($orden !== null && $orden->estado !== 'ANULADA') {
            if (in_array($orden->estado, ['PENDIENTE_VISACION', 'LISTA_PAGO'], true)) {
                throw new M11ConflictoException(
                    'ORDEN_M09_HABILITADA',
                    'Existe una orden de pago habilitada. Concilie invalidándola en M09 o acredite el pago.',
                );
            }
            if ($orden->estado === 'PAGADO_ACREDITADO') {
                throw new M11ConflictoException('ESTADO_INVALIDO', 'La partida tiene pago acreditado.');
            }
        }

        return DB::transaction(function () use ($actor, $liquidacion, $partida, $partidaId, $clave, $motivoLimpio) {
            $partida = M06LiquidacionPartida::query()->lockForUpdate()->findOrFail($partida->id);
            $partida->cerrada_sin_pago_at = now();
            $partida->cerrada_sin_pago_motivo = $motivoLimpio;
            $partida->save();

            $operacionId = hash('sha256', 'M06|CERRAR_SIN_PAGO|'.$partida->id);
            $this->auditoria->registrar('PARTIDA_CERRADA_SIN_PAGO', $actor->id, [
                'liquidacion_id' => $liquidacion->id,
                'partida_id' => $partida->id,
                'motivo' => $motivoLimpio,
            ], (string) $liquidacion->id, $operacionId);

            $body = ['data' => $this->proyectar($partida)];
            M11MutacionIdempotencia::query()->create([
                'clave' => $clave,
                'actor_id' => $actor->id,
                'accion' => self::ACCION,
                'recurso_tipo' => self::RECURSO,
                'recurso_id' => $partidaId,
                'http_status' => 200,
                'resultado' => $body,
            ]);

            return ['status' => 200, 'body' => $body];
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function proyectar(M06LiquidacionPartida $p): array
    {
        return [
            'partida_id' => (int) $p->id,
            'cerrada_sin_pago' => $p->cerrada_sin_pago_at !== null,
            'cerrada_sin_pago_motivo' => $p->cerrada_sin_pago_motivo,
            'orden_id' => $p->m09_orden_id,
        ];
    }
}